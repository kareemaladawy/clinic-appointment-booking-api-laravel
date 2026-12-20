<?php

namespace App\Console\Commands;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Constants\UserRole;
use App\Modules\Appointments\Entities\AppointmentStatus;
use App\Modules\Users\Services\UsersService;
use App\Support\Time\IsoTime;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-044 / SC-001: fires N parallel POST /v1/appointments for ONE free slot against a running
 * API (API_BASE_URL) and prints the result per status, plus the active-appointment count from
 * the database. Exits non-zero unless exactly 1 x 201 and N-1 x 409.
 *
 * Patients are created and their access tokens minted directly with the shared signing secret,
 * so the setup never trips the per-IP register/login rate limits; only the bookings go over HTTP.
 * The API must serve requests in parallel: use `docker compose --profile app up -d`.
 */
final class ConcurrentBookingDemo extends Command
{
    protected $signature = 'demo:concurrent-booking {--requests=20}';

    protected $description = 'Fire parallel bookings for one slot and count the outcomes';

    private const PASSWORD = 'demo-patient-password';

    private const TIMEOUT_SECONDS = 30;

    public function handle(UsersService $users, AccessTokenService $accessTokens, ConnectionInterface $db, Clock $clock): int
    {
        $baseUrl = rtrim((string) (getenv('API_BASE_URL') ?: ($_ENV['API_BASE_URL'] ?? '')), '/');
        if (preg_match('#^https?://#', $baseUrl) !== 1) {
            $this->error('API_BASE_URL must be an http(s):// URL.');

            return self::FAILURE;
        }
        $n = max(2, (int) $this->option('requests'));

        $slotId = $db->table('slots AS s')
            ->select('s.id')
            ->whereNull('s.deleted_at')
            ->where('s.starts_at', '>', IsoTime::format($clock->now()))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('appointments AS a')
                ->whereColumn('a.slot_id', 's.id')->where('a.status', AppointmentStatus::Active->value))
            ->orderBy('s.starts_at')
            ->value('s.id');
        if ($slotId === null) {
            $this->error('No free future slot: run php artisan db:seed first.');

            return self::FAILURE;
        }

        $tokens = [];
        $run = Str::lower(Str::random(6));
        for ($i = 0; $i < $n; $i++) {
            $email = "demo-{$run}-{$i}@demo.local";
            $patient = $users->create($email, self::PASSWORD, UserRole::Patient);
            $tokens[] = $accessTokens->issue($patient->id, UserRole::Patient)->token;
        }

        $this->info("Firing {$n} parallel bookings for slot {$slotId} ...");
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $token) => $pool->timeout(self::TIMEOUT_SECONDS)
                ->withHeaders([HttpHeader::AUTHORIZATION => HttpHeader::BEARER_PREFIX.$token])
                ->post("{$baseUrl}/v1/appointments", ['slotId' => $slotId]),
            $tokens,
        ));

        $byStatus = [];
        foreach ($responses as $response) {
            $key = $response instanceof HttpResponse ? (string) $response->status() : 'transport-error';
            $byStatus[$key] = ($byStatus[$key] ?? 0) + 1;
        }
        ksort($byStatus);
        foreach ($byStatus as $status => $count) {
            $this->line("  HTTP {$status}: {$count}");
        }
        $active = $db->table('appointments')->where('slot_id', $slotId)->where('status', AppointmentStatus::Active->value)->count();
        $this->line("  Active appointments for the slot in the database: {$active}");

        $ok = ($byStatus[(string) Response::HTTP_CREATED] ?? 0) === 1
            && ($byStatus[(string) Response::HTTP_CONFLICT] ?? 0) === $n - 1
            && $active === 1;
        $ok ? $this->info('PASS: exactly one booking succeeded.') : $this->error('FAIL: expected 1 x 201 and '.($n - 1).' x 409.');

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
