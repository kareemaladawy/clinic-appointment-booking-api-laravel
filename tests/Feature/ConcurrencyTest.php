<?php

namespace Tests\Feature;

use App\Infrastructure\Constants\Infrastructure;
use App\Infrastructure\Database\Ids;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Symfony\Component\Process\Process;
use Tests\Support\Actors;
use Tests\Support\FrozenClock;
use Tests\TestCase;

/**
 * Real concurrency (SC-001, SC-002a, US4-6, US7-5): N separate PHP processes, each a full app
 * instance with its own Postgres connection, send their request at the same instant. Data must be
 * committed for the children to see it, so this class does not use RefreshDatabase; it truncates
 * before and after each test instead.
 */
final class ConcurrencyTest extends TestCase
{
    use Actors;

    private const TABLES = 'appointments, slots, doctors, specialties, refresh_tokens, users';

    /** Time for every child to boot before the shared start instant. */
    private const BOOT_GRACE_SECONDS = 3.0;

    protected FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        if (! RefreshDatabaseState::$migrated) {
            Artisan::call('migrate:fresh', ['--drop-types' => true, '--force' => true]);
            RefreshDatabaseState::$migrated = true;
        }
        $this->truncate();
        Redis::connection(Infrastructure::REDIS_CACHE_CONNECTION)->flushdb();
        // Children use the real clock, so slots are created relative to real time.
        $this->clock = new FrozenClock;
    }

    protected function tearDown(): void
    {
        $this->truncate();
        parent::tearDown();
    }

    public function test_twenty_parallel_bookings_of_one_slot_yield_exactly_one_success(): void
    {
        $slot = $this->slot($this->doctor()['id'], 120);
        $requests = [];
        for ($i = 0; $i < 20; $i++) {
            $requests[] = ['method' => 'POST', 'uri' => '/v1/appointments', 'token' => $this->patient()['token'], 'body' => ['slotId' => $slot->id]];
        }

        $results = $this->runConcurrently($requests);

        $statuses = array_count_values(array_column($results, 'status'));
        $this->assertSame([201 => 1, 409 => 19], $this->sorted($statuses));
        foreach ($results as $result) {
            if ($result['status'] === 409) {
                $this->assertSame('SLOT_ALREADY_BOOKED', $result['body']['code']);
            }
        }
        $this->assertSame(1, $this->activeAppointmentsForSlot($slot->id));
    }

    public function test_one_patient_booking_two_overlapping_slots_at_once_gets_at_most_one(): void
    {
        $patient = $this->patient();
        $a = $this->slot($this->doctor()['id'], 120, 30);
        $b = $this->slot($this->doctor()['id'], 130, 30);

        $results = $this->runConcurrently([
            ['method' => 'POST', 'uri' => '/v1/appointments', 'token' => $patient['token'], 'body' => ['slotId' => $a->id]],
            ['method' => 'POST', 'uri' => '/v1/appointments', 'token' => $patient['token'], 'body' => ['slotId' => $b->id]],
        ]);

        $this->assertSame([201 => 1, 409 => 1], $this->sorted(array_count_values(array_column($results, 'status'))));
        $this->assertSame(1, DB::table('appointments')->where('patient_id', $patient['id'])->where('status', 'active')->count());
    }

    public function test_two_reschedules_to_the_same_slot_one_wins_and_the_loser_keeps_their_booking(): void
    {
        $doctorId = $this->doctor()['id'];
        $target = $this->slot($doctorId, 300);
        $p1 = $this->patient();
        $p2 = $this->patient();
        $a1 = $this->bookDirect($p1['id'], $this->slot($doctorId, 120)->id);
        $a2 = $this->bookDirect($p2['id'], $this->slot($doctorId, 180)->id);

        $results = $this->runConcurrently([
            ['method' => 'POST', 'uri' => "/v1/appointments/{$a1}/reschedule", 'token' => $p1['token'], 'body' => ['slotId' => $target->id]],
            ['method' => 'POST', 'uri' => "/v1/appointments/{$a2}/reschedule", 'token' => $p2['token'], 'body' => ['slotId' => $target->id]],
        ]);

        $this->assertSame([200 => 1, 409 => 1], $this->sorted(array_count_values(array_column($results, 'status'))));
        $this->assertSame(1, $this->activeAppointmentsForSlot($target->id));
        foreach ([$p1['id'], $p2['id']] as $patientId) {
            $this->assertSame(1, DB::table('appointments')->where('patient_id', $patientId)->where('status', 'active')->count());
        }
    }

    public function test_two_overlapping_slot_creations_for_one_doctor_one_succeeds(): void
    {
        $doctor = $this->doctor();
        $start = $this->clock->now()->addDay();
        $body = fn (int $offsetMinutes): array => [
            'startsAt' => IsoTime::format($start->addSeconds(Duration::minutes($offsetMinutes))),
            'endsAt' => IsoTime::format($start->addSeconds(Duration::minutes($offsetMinutes + 60))),
        ];

        $results = $this->runConcurrently([
            ['method' => 'POST', 'uri' => '/v1/slots', 'token' => $doctor['token'], 'body' => $body(0)],
            ['method' => 'POST', 'uri' => '/v1/slots', 'token' => $doctor['token'], 'body' => $body(30)],
        ]);

        $this->assertSame([201 => 1, 409 => 1], $this->sorted(array_count_values(array_column($results, 'status'))));
        $this->assertSame(1, DB::table('slots')->where('doctor_id', $doctor['id'])->whereNull('deleted_at')->count());
    }

    public function test_booking_versus_deleting_the_same_slot_exactly_one_wins(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id'], 120);

        $results = $this->runConcurrently([
            ['method' => 'POST', 'uri' => '/v1/appointments', 'token' => $this->patient()['token'], 'body' => ['slotId' => $slot->id]],
            ['method' => 'DELETE', 'uri' => "/v1/slots/{$slot->id}", 'token' => $doctor['token'], 'body' => null],
        ]);

        [$book, $delete] = [$results[0]['status'], $results[1]['status']];
        $this->assertTrue(
            ($book === 201 && $delete === 409) || ($book === 404 && $delete === 204),
            "unexpected outcome: book={$book}, delete={$delete}",
        );
        $deleted = DB::table('slots')->where('id', $slot->id)->value('deleted_at') !== null;
        $this->assertSame($deleted ? 0 : 1, $this->activeAppointmentsForSlot($slot->id));
    }

    /**
     * @param  list<array{method: string, uri: string, token: string, body: mixed}>  $requests
     * @return list<array{status: int, body: mixed}>
     */
    private function runConcurrently(array $requests): array
    {
        $startAt = microtime(true) + self::BOOT_GRACE_SECONDS;
        $processes = [];
        $files = [];
        foreach ($requests as $request) {
            $file = tempnam(sys_get_temp_dir(), 'clinic-worker-');
            file_put_contents($file, json_encode($request + ['startAt' => $startAt], JSON_THROW_ON_ERROR));
            $files[] = $file;
            $process = new Process([PHP_BINARY, base_path('tests/Support/http_worker.php'), $file], base_path(), null, null, 60);
            $process->start();
            $processes[] = $process;
        }

        $results = [];
        foreach ($processes as $i => $process) {
            $process->wait();
            @unlink($files[$i]);
            $decoded = json_decode($process->getOutput(), true);
            $this->assertIsArray($decoded, 'worker failed: '.$process->getErrorOutput().$process->getOutput());
            $results[] = $decoded;
        }
        $this->assertGreaterThan($startAt, microtime(true), 'workers must not finish before the start instant');

        return $results;
    }

    private function bookDirect(string $patientId, string $slotId): string
    {
        $id = Ids::new();
        DB::table('appointments')->insert(['id' => $id, 'slot_id' => $slotId, 'patient_id' => $patientId, 'status' => 'active']);

        return $id;
    }

    /**
     * @param  array<int, int>  $counts
     * @return array<int, int>
     */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }

    private function truncate(): void
    {
        DB::statement('TRUNCATE '.self::TABLES.' CASCADE');
    }
}
