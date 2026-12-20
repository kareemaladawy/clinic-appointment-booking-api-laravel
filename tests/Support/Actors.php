<?php

namespace Tests\Support;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Auth\PasswordHasher;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\Ids;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Users\Repositories\UsersRepository;
use App\Support\Time\Duration;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builders for test data. Users are inserted with one precomputed argon2id hash of
 * Actors::PASSWORD, so tests don't pay a hash per user.
 */
trait Actors
{
    public const PASSWORD = 'correct-horse-battery';

    private static ?string $passwordHash = null;

    private int $actorSequence = 0;

    /** @return array{id: string, email: string, token: string} */
    protected function patient(?string $email = null): array
    {
        return $this->user(UserRole::Patient, $email);
    }

    /** @return array{id: string, email: string, token: string} */
    protected function admin(): array
    {
        return $this->user(UserRole::Admin, null);
    }

    /** @return array{id: string, email: string, token: string, specialtyId: string} */
    protected function doctor(?string $specialtyId = null, ?string $displayName = null): array
    {
        $user = $this->user(UserRole::Doctor, null);
        $specialtyId ??= $this->specialty();
        DB::table('doctors')->insert([
            'user_id' => $user['id'],
            'specialty_id' => $specialtyId,
            'display_name' => $displayName ?? 'Dr. Test '.$this->actorSequence,
            'slug' => 'dr-test-'.substr($user['id'], -12),
        ]);

        return $user + ['specialtyId' => $specialtyId];
    }

    protected function specialty(?string $name = null): string
    {
        $id = Ids::new();
        DB::table('specialties')->insert(['id' => $id, 'name' => $name ?? 'Specialty '.$id]);

        return $id;
    }

    /** A live slot starting $startsInMinutes from the frozen "now". */
    protected function slot(string $doctorId, int $startsInMinutes = 60, int $durationMinutes = 30): Slot
    {
        $startsAt = $this->clock->now()->addSeconds(Duration::minutes($startsInMinutes));
        $endsAt = $startsAt->addSeconds(Duration::minutes($durationMinutes));
        $id = Ids::new();
        DB::table('slots')->insert([
            'id' => $id,
            'doctor_id' => $doctorId,
            'starts_at' => $startsAt->toIso8601ZuluString('millisecond'),
            'ends_at' => $endsAt->toIso8601ZuluString('millisecond'),
        ]);

        return new Slot($id, $doctorId, $startsAt, $endsAt);
    }

    /** @return array<string, string> */
    protected function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    /**
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    protected function book(string $token, string $slotId, array $headers = []): TestResponse
    {
        return $this->postJson('/v1/appointments', ['slotId' => $slotId], $this->bearer($token) + $headers);
    }

    protected function tokenFor(string $userId, UserRole $role): string
    {
        return $this->app->make(AccessTokenService::class)->issue($userId, $role)->token;
    }

    protected function activeAppointmentsForSlot(string $slotId): int
    {
        return DB::table('appointments')->where('slot_id', $slotId)->where('status', 'active')->count();
    }

    /** @return array{id: string, email: string, token: string} */
    private function user(UserRole $role, ?string $email): array
    {
        $this->actorSequence++;
        $email ??= $role->value.'-'.$this->actorSequence.'-'.substr(Ids::new(), -8).'@test.local';
        self::$passwordHash ??= $this->app->make(PasswordHasher::class)->hash(self::PASSWORD);
        $user = $this->app->make(UsersRepository::class)->insert(Ids::new(), strtolower($email), self::$passwordHash, $role);

        return ['id' => $user->id, 'email' => $user->email, 'token' => $this->tokenFor($user->id, $role)];
    }
}
