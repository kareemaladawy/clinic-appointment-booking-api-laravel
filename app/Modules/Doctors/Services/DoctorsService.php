<?php

namespace App\Modules\Doctors\Services;

use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Logging\AppLogger;
use App\Infrastructure\Pagination\CursorCodec;
use App\Infrastructure\Pagination\CursorPage;
use App\Modules\Doctors\Entities\Doctor;
use App\Modules\Doctors\Repositories\DoctorsRepository;
use App\Modules\Specialties\Services\SpecialtiesService;
use App\Modules\Users\Services\UsersService;
use App\Support\Pagination\KeysetPosition;
use App\Support\Text\Slug;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

class DoctorsService
{
    public const SPECIALTY_FIELD = 'specialtyId';

    /** Two doctors with the same name created at the same instant can race for one slug. */
    public const SLUG_RETRY_ATTEMPTS = 3;

    public const SLUG_BACKFILL_BATCH_SIZE = 500;

    private const LIST_SORT = 'displayName';

    public function __construct(
        private readonly DoctorsRepository $doctors,
        private readonly UsersService $users,
        private readonly SpecialtiesService $specialties,
        private readonly CursorCodec $cursors,
        private readonly Transactions $transactions,
        private readonly Clock $clock,
    ) {}

    /**
     * Creates the doctor-role account and the profile in ONE transaction: both or neither (FR-014).
     *
     * @throws AppException 409 EMAIL_ALREADY_REGISTERED, 422 UNKNOWN_SPECIALTY
     */
    public function create(string $email, string $password, string $displayName, string $specialtyId): Doctor
    {
        $this->assertSpecialtyExists($specialtyId);
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->transactions->run(function () use ($email, $password, $displayName, $specialtyId): Doctor {
                    $user = $this->users->create($email, $password, UserRole::Doctor);
                    $this->doctors->insert($user->id, $specialtyId, trim($displayName), $this->nextSlug($displayName));

                    return $this->get($user->id);
                });
            } catch (QueryException $e) {
                if (PgError::isUniqueViolation($e, DbConstraint::DOCTORS_SLUG_UNIQUE) && $attempt < self::SLUG_RETRY_ATTEMPTS) {
                    continue;
                }
                throw $this->mapSpecialtyViolation($e);
            }
        }
    }

    /** The slug is not changed by a rename, so published links stay stable. */
    public function update(string $doctorId, ?string $displayName, ?string $specialtyId): Doctor
    {
        if ($specialtyId !== null) {
            $this->assertSpecialtyExists($specialtyId);
        }
        $changes = array_filter(
            ['display_name' => $displayName === null ? null : trim($displayName), 'specialty_id' => $specialtyId],
            fn (?string $v): bool => $v !== null,
        );
        try {
            $updated = $this->doctors->update($doctorId, $changes, $this->clock->now());
        } catch (QueryException $e) {
            throw $this->mapSpecialtyViolation($e);
        }
        if (! $updated) {
            throw new AppException(ErrorCode::DOCTOR_NOT_FOUND, Response::HTTP_NOT_FOUND);
        }

        return $this->get($doctorId);
    }

    /** @throws AppException 404 DOCTOR_NOT_FOUND */
    public function get(string $doctorId): Doctor
    {
        return $this->doctors->find($doctorId)
            ?? throw new AppException(ErrorCode::DOCTOR_NOT_FOUND, Response::HTTP_NOT_FOUND);
    }

    public function exists(string $doctorId): bool
    {
        return $this->doctors->exists($doctorId);
    }

    /** Must be called inside a transaction; the lock is held until it ends. */
    public function lockForSlotCreation(string $doctorId): bool
    {
        return $this->doctors->lockNoKeyUpdate($doctorId);
    }

    /** @return CursorPage<Doctor> */
    public function list(?string $specialtyId, ?int $size, ?string $cursor): CursorPage
    {
        $page = $this->cursors->pageRequest($size, $cursor, ['specialtyId' => $specialtyId, 'sort' => self::LIST_SORT]);

        return $this->cursors->page(
            $this->doctors->list($specialtyId, $page),
            $page,
            fn (Doctor $d): KeysetPosition => new KeysetPosition($d->displayName, $d->id),
        );
    }

    /**
     * Step 2 of the zero-downtime slug change (research B11): fills missing slugs in keyset
     * batches, one short transaction per batch, so no lock is held for the whole table.
     * Idempotent: rows that already have a slug are skipped.
     *
     * @return int number of doctors updated
     */
    public function backfillSlugs(int $batchSize = self::SLUG_BACKFILL_BATCH_SIZE): int
    {
        $logger = AppLogger::for(self::class);
        $total = 0;
        $after = null;
        while (($batch = $this->doctors->missingSlugBatch($after, $batchSize)) !== []) {
            $this->transactions->run(function () use ($batch): void {
                foreach ($batch as $row) {
                    $this->doctors->setSlugIfMissing($row->userId, $this->nextSlug($row->displayName));
                }
            });
            $total += count($batch);
            $after = $batch[array_key_last($batch)]->userId;
            $logger->info('Slug backfill batch done', ['batchSize' => count($batch), 'total' => $total]);
        }

        return $total;
    }

    private function nextSlug(string $displayName): string
    {
        $base = Slug::from($displayName);

        return Slug::firstAvailable($base, $this->doctors->slugsStartingWith($base));
    }

    private function assertSpecialtyExists(string $specialtyId): void
    {
        if (! $this->specialties->exists($specialtyId)) {
            throw AppException::forField(ErrorCode::UNKNOWN_SPECIALTY, Response::HTTP_UNPROCESSABLE_ENTITY, self::SPECIALTY_FIELD);
        }
    }

    /** The FK is the backstop when a specialty disappears between the check and the write. */
    private function mapSpecialtyViolation(QueryException $e): \Throwable
    {
        return PgError::isForeignKeyViolation($e, DbConstraint::DOCTORS_SPECIALTY_FK)
            ? AppException::forField(ErrorCode::UNKNOWN_SPECIALTY, Response::HTTP_UNPROCESSABLE_ENTITY, self::SPECIALTY_FIELD)
            : $e;
    }
}
