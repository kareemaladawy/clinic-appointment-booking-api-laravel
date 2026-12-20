<?php

namespace Database\Seeders;

use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Modules\Doctors\Services\DoctorsService;
use App\Modules\Slots\Services\SlotsService;
use App\Modules\Specialties\Services\SpecialtiesService;
use App\Modules\Users\Services\UsersService;
use App\Support\Text\Email;
use App\Support\Time\Duration;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Local development data (FR-042), separate from migrations: one admin, three doctors in three
 * specialties, and two weeks of 30-minute weekday slots from 09:00 to 17:00 UTC.
 * Idempotent: re-running skips what already exists.
 *
 * Requires the script-only variables SEED_ADMIN_EMAIL, SEED_ADMIN_PASSWORD and
 * SEED_DOCTOR_PASSWORD (the app itself never reads them).
 */
final class DatabaseSeeder extends Seeder
{
    private const DOCTORS = [
        ['email' => 'dr.ada.cardio@clinic.local', 'displayName' => 'Dr. Ada Hart', 'specialty' => 'Cardiology'],
        ['email' => 'dr.ben.derma@clinic.local', 'displayName' => 'Dr. Ben Skinner', 'specialty' => 'Dermatology'],
        ['email' => 'dr.cleo.peds@clinic.local', 'displayName' => 'Dr. Cleo Young', 'specialty' => 'Pediatrics'],
    ];

    private const DAYS_AHEAD = 14;

    private const FIRST_SLOT_HOUR = 9;

    private const LAST_SLOT_END_HOUR = 17;

    private const SLOT_MINUTES = 30;

    private const SEED_PASSWORD_MIN = 12;

    public function run(
        UsersService $users,
        SpecialtiesService $specialties,
        DoctorsService $doctors,
        SlotsService $slots,
        ConnectionInterface $db,
        Clock $clock,
    ): void {
        $env = $this->validatedEnv();

        if (! $users->existsByEmail($env['SEED_ADMIN_EMAIL'])) {
            $users->create($env['SEED_ADMIN_EMAIL'], $env['SEED_ADMIN_PASSWORD'], UserRole::Admin);
        }

        $created = 0;
        foreach (self::DOCTORS as $spec) {
            $specialtyId = $db->table('specialties')->whereRaw('lower(name) = lower(?)', [$spec['specialty']])->value('id')
                ?? $specialties->create($spec['specialty'])->id;
            $doctorId = $db->table('users')->where('email', Email::normalize($spec['email']))->value('id')
                ?? $doctors->create($spec['email'], $env['SEED_DOCTOR_PASSWORD'], $spec['displayName'], $specialtyId)->id;

            $day = $clock->now()->startOfDay()->addDay();
            for ($i = 0; $i < self::DAYS_AHEAD; $i++, $day = $day->addDay()) {
                if ($day->isWeekend()) {
                    continue;
                }
                $start = $day->setTime(self::FIRST_SLOT_HOUR, 0);
                $dayEnd = $day->setTime(self::LAST_SLOT_END_HOUR, 0);
                while ($start < $dayEnd) {
                    $end = $start->addSeconds(Duration::minutes(self::SLOT_MINUTES));
                    try {
                        $slots->create((string) $doctorId, $start, $end);
                        $created++;
                    } catch (AppException $e) {
                        if ($e->errorCode !== ErrorCode::SLOT_OVERLAP) {
                            throw $e;
                        }
                    }
                    $start = $end;
                }
            }
        }

        $this->command?->info('Seeded admin '.$env['SEED_ADMIN_EMAIL'].', '.count(self::DOCTORS).' doctors, '.$created.' new slots.');
    }

    /** @return array{SEED_ADMIN_EMAIL: string, SEED_ADMIN_PASSWORD: string, SEED_DOCTOR_PASSWORD: string} */
    private function validatedEnv(): array
    {
        $env = [
            'SEED_ADMIN_EMAIL' => getenv('SEED_ADMIN_EMAIL') ?: ($_ENV['SEED_ADMIN_EMAIL'] ?? null),
            'SEED_ADMIN_PASSWORD' => getenv('SEED_ADMIN_PASSWORD') ?: ($_ENV['SEED_ADMIN_PASSWORD'] ?? null),
            'SEED_DOCTOR_PASSWORD' => getenv('SEED_DOCTOR_PASSWORD') ?: ($_ENV['SEED_DOCTOR_PASSWORD'] ?? null),
        ];
        $password = ['required', 'string', 'min:'.self::SEED_PASSWORD_MIN, 'max:'.InputLimits::PASSWORD_MAX];
        $validator = Validator::make($env, [
            'SEED_ADMIN_EMAIL' => ['required', 'email:rfc', 'max:'.InputLimits::EMAIL_MAX],
            'SEED_ADMIN_PASSWORD' => $password,
            'SEED_DOCTOR_PASSWORD' => $password,
        ]);
        if ($validator->fails()) {
            throw new RuntimeException('Invalid seed configuration: '.implode(', ', array_keys($validator->errors()->toArray())));
        }

        /** @var array{SEED_ADMIN_EMAIL: string, SEED_ADMIN_PASSWORD: string, SEED_DOCTOR_PASSWORD: string} */
        return $env;
    }
}
