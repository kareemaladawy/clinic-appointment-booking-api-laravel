<?php

namespace App\Modules\Specialties\Services;

use App\Infrastructure\Constants\DbConstraint;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Database\PgError;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Pagination\CursorCodec;
use App\Infrastructure\Pagination\CursorPage;
use App\Modules\Specialties\Entities\Specialty;
use App\Modules\Specialties\Repositories\SpecialtiesRepository;
use App\Support\Pagination\KeysetPosition;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpFoundation\Response;

class SpecialtiesService
{
    public const NAME_FIELD = 'name';

    private const LIST_SORT = 'name';

    public function __construct(
        private readonly SpecialtiesRepository $specialties,
        private readonly CursorCodec $cursors,
        private readonly Transactions $transactions,
    ) {}

    /** @throws AppException 409 SPECIALTY_NAME_TAKEN (case-insensitive) */
    public function create(string $name): Specialty
    {
        try {
            return $this->transactions->run(fn (): Specialty => $this->specialties->insert(Ids::new(), trim($name)));
        } catch (QueryException $e) {
            if (PgError::isUniqueViolation($e, DbConstraint::SPECIALTIES_NAME_UNIQUE)) {
                throw AppException::forField(ErrorCode::SPECIALTY_NAME_TAKEN, Response::HTTP_CONFLICT, self::NAME_FIELD);
            }
            throw $e;
        }
    }

    public function exists(string $id): bool
    {
        return $this->specialties->exists($id);
    }

    /** @return CursorPage<Specialty> */
    public function list(?int $size, ?string $cursor): CursorPage
    {
        $page = $this->cursors->pageRequest($size, $cursor, ['sort' => self::LIST_SORT]);

        return $this->cursors->page(
            $this->specialties->list($page),
            $page,
            fn (Specialty $s): KeysetPosition => new KeysetPosition($s->name, $s->id),
        );
    }
}
