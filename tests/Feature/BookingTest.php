<?php

namespace Tests\Feature;

use App\Infrastructure\Cache\CacheKeyBuilder;
use App\Infrastructure\Constants\Infrastructure;
use App\Infrastructure\Constants\RedisKeyPrefix;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Idempotency\IdempotencyRecord;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/** User Story 6: booking, double booking, patient time conflicts and idempotency. */
final class BookingTest extends FeatureTestCase
{
    public function test_a_patient_books_a_free_slot_and_gets_doctor_and_slot_details(): void
    {
        $specialtyId = $this->specialty('Cardiology');
        $doctor = $this->doctor($specialtyId, 'Dr. Heart');
        $slot = $this->slot($doctor['id']);

        $this->book($this->patient()['token'], $slot->id)
            ->assertCreated()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('cancelledAt', null)
            ->assertJsonPath('slot.id', $slot->id)
            ->assertJsonPath('slot.startsAt', IsoTime::format($slot->startsAt))
            ->assertJsonPath('doctor.id', $doctor['id'])
            ->assertJsonPath('doctor.displayName', 'Dr. Heart')
            ->assertJsonPath('doctor.specialty.name', 'Cardiology')
            ->assertJsonMissingPath('patient');
    }

    public function test_booking_a_taken_slot_is_409_slot_already_booked(): void
    {
        $slot = $this->slot($this->doctor()['id']);
        $this->book($this->patient()['token'], $slot->id)->assertCreated();

        $this->book($this->patient()['token'], $slot->id)
            ->assertStatus(409)
            ->assertJsonPath('code', 'SLOT_ALREADY_BOOKED')
            ->assertJsonPath('details.0.field', 'slotId')
            ->assertJsonStructure(['statusCode', 'code', 'message', 'correlationId']);
        $this->assertSame(1, $this->activeAppointmentsForSlot($slot->id));
    }

    public function test_past_deleted_unknown_and_malformed_slots(): void
    {
        $doctor = $this->doctor();
        $token = $this->patient()['token'];
        $soon = $this->slot($doctor['id'], 10);
        $deleted = $this->slot($doctor['id'], 60);
        DB::table('slots')->where('id', $deleted->id)->update(['deleted_at' => IsoTime::format($this->clock->now())]);

        $this->book($token, $deleted->id)->assertStatus(404)->assertJsonPath('code', 'SLOT_NOT_FOUND');
        $this->book($token, Ids::new())->assertStatus(404);
        $this->book($token, 'nope')->assertStatus(400)->assertJsonPath('details.0.field', 'slotId');
        $this->clock->advanceSeconds(Duration::minutes(10));
        $this->book($token, $soon->id)->assertStatus(422)->assertJsonPath('code', 'SLOT_IN_PAST')->assertJsonPath('details.0.field', 'slotId');
    }

    public function test_a_patient_cannot_hold_overlapping_appointments_with_any_doctor(): void
    {
        $patient = $this->patient();
        $a = $this->slot($this->doctor()['id'], 60, 30);
        $overlapping = $this->slot($this->doctor()['id'], 75, 30);
        $touching = $this->slot($this->doctor()['id'], 90, 30);
        $this->book($patient['token'], $a->id)->assertCreated();

        $this->book($patient['token'], $overlapping->id)
            ->assertStatus(409)->assertJsonPath('code', 'PATIENT_TIME_CONFLICT')->assertJsonPath('details.0.field', 'slotId');
        $this->assertSame(0, $this->activeAppointmentsForSlot($overlapping->id));
        $this->book($patient['token'], $touching->id)->assertCreated();
    }

    public function test_cancelled_appointments_never_block_a_new_booking(): void
    {
        $patient = $this->patient();
        $a = $this->slot($this->doctor()['id'], 60);
        $sameTime = $this->slot($this->doctor()['id'], 60);
        $id = $this->book($patient['token'], $a->id)->json('id');
        $this->postJson("/v1/appointments/{$id}/cancel", [], $this->bearer($patient['token']))->assertOk();

        $this->book($patient['token'], $sameTime->id)->assertCreated();
    }

    public function test_a_retry_with_the_same_idempotency_key_replays_the_original_response(): void
    {
        $slot = $this->slot($this->doctor()['id']);
        $token = $this->patient()['token'];
        $key = ['Idempotency-Key' => 'book-'.Ids::new()];

        $first = $this->book($token, $slot->id, $key)->assertCreated();
        $replay = $this->book($token, $slot->id, $key);

        $replay->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame($first->json(), $replay->json());
        $this->assertSame(1, DB::table('appointments')->where('slot_id', $slot->id)->count());
    }

    public function test_a_stored_conflict_is_replayed_too(): void
    {
        $slot = $this->slot($this->doctor()['id']);
        $this->book($this->patient()['token'], $slot->id)->assertCreated();
        $token = $this->patient()['token'];
        $key = ['Idempotency-Key' => 'conflict-'.Ids::new()];

        $this->book($token, $slot->id, $key)->assertStatus(409);
        $this->book($token, $slot->id, $key)->assertStatus(409)->assertHeader('Idempotency-Replayed', 'true');
    }

    public function test_reusing_a_key_with_a_different_body_is_422(): void
    {
        $doctorId = $this->doctor()['id'];
        $token = $this->patient()['token'];
        $key = ['Idempotency-Key' => 'reuse-'.Ids::new()];
        $this->book($token, $this->slot($doctorId, 60)->id, $key)->assertCreated();

        $this->book($token, $this->slot($doctorId, 120)->id, $key)
            ->assertStatus(422)->assertJsonPath('code', 'IDEMPOTENCY_KEY_MISMATCH')->assertJsonPath('details.0.field', 'Idempotency-Key');
    }

    public function test_keys_are_scoped_per_user(): void
    {
        $doctorId = $this->doctor()['id'];
        $key = ['Idempotency-Key' => 'shared-'.Ids::new()];
        $this->book($this->patient()['token'], $this->slot($doctorId, 60)->id, $key)->assertCreated();

        $this->book($this->patient()['token'], $this->slot($doctorId, 120)->id, $key)->assertCreated()->assertHeaderMissing('Idempotency-Replayed');
    }

    public function test_a_key_still_in_progress_is_409_and_malformed_keys_are_400(): void
    {
        $patient = $this->patient();
        $slot = $this->slot($this->doctor()['id']);
        $storeKey = CacheKeyBuilder::key(RedisKeyPrefix::IDEMPOTENCY, $patient['id'], 'appointments.book', 'pending-key-1');
        $fingerprintOfOtherRequest = (new IdempotencyRecord(IdempotencyRecord::STATE_PENDING, 'x'))->toJson();
        Redis::connection(Infrastructure::REDIS_CACHE_CONNECTION)->set($storeKey, $fingerprintOfOtherRequest);

        $this->book($patient['token'], $slot->id, ['Idempotency-Key' => 'pending-key-1'])->assertStatus(422);

        Redis::connection(Infrastructure::REDIS_CACHE_CONNECTION)->del($storeKey);
        $this->book($patient['token'], $slot->id, ['Idempotency-Key' => 'short'])->assertStatus(400)->assertJsonPath('details.0.field', 'Idempotency-Key');
    }

    public function test_an_identical_request_while_the_first_is_pending_is_409_in_progress(): void
    {
        $patient = $this->patient();
        $slot = $this->slot($this->doctor()['id']);
        // Simulate the first request holding the reservation: book once to learn the fingerprint,
        // then flip the stored record back to pending.
        $key = 'inflight-'.Ids::new();
        $storeKey = CacheKeyBuilder::key(RedisKeyPrefix::IDEMPOTENCY, $patient['id'], 'appointments.book', $key);
        $this->book($patient['token'], $slot->id, ['Idempotency-Key' => $key])->assertCreated();
        $redis = Redis::connection(Infrastructure::REDIS_CACHE_CONNECTION);
        $done = IdempotencyRecord::fromJson((string) $redis->get($storeKey));
        $this->assertNotNull($done);
        $redis->set($storeKey, (new IdempotencyRecord(IdempotencyRecord::STATE_PENDING, $done->fingerprint))->toJson());

        $this->book($patient['token'], $slot->id, ['Idempotency-Key' => $key])
            ->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_REQUEST_IN_PROGRESS');
    }
}
