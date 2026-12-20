<?php

namespace Tests\Feature;

use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\Ids;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Support\Facades\DB;

/** User Story 7: cancel and reschedule, atomically (SC-002). */
final class CancelRescheduleTest extends FeatureTestCase
{
    public function test_cancel_sets_status_and_time_and_frees_the_slot(): void
    {
        $slot = $this->slot($this->doctor()['id']);
        $patient = $this->patient();
        $id = $this->book($patient['token'], $slot->id)->json('id');

        $this->postJson("/v1/appointments/{$id}/cancel", [], $this->bearer($patient['token']))
            ->assertOk()
            ->assertJsonPath('status', 'cancelled')
            ->assertJsonPath('cancelledAt', IsoTime::format($this->clock->now()));

        $this->assertSame(0, $this->activeAppointmentsForSlot($slot->id));
        $this->book($this->patient()['token'], $slot->id)->assertCreated();
    }

    public function test_cancelling_twice_or_after_the_start_is_409(): void
    {
        $patient = $this->patient();
        $headers = $this->bearer($patient['token']);
        $first = $this->book($patient['token'], $this->slot($this->doctor()['id'], 30)->id)->json('id');
        $second = $this->book($patient['token'], $this->slot($this->doctor()['id'], 120)->id)->json('id');
        $this->postJson("/v1/appointments/{$second}/cancel", [], $headers)->assertOk();

        $this->postJson("/v1/appointments/{$second}/cancel", [], $headers)->assertStatus(409)->assertJsonPath('code', 'APPOINTMENT_NOT_ACTIVE');
        $this->clock->advanceSeconds(Duration::minutes(30));
        // The 15-minute access token expired with the time jump; sign in again.
        $headers = $this->bearer($this->tokenFor($patient['id'], UserRole::Patient));
        $this->postJson("/v1/appointments/{$first}/cancel", [], $headers)->assertStatus(409)->assertJsonPath('code', 'APPOINTMENT_ALREADY_STARTED');
    }

    public function test_doctors_and_admins_cannot_cancel_and_unknown_ids_are_404(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $id = $this->book($patient['token'], $this->slot($doctor['id'])->id)->json('id');

        $this->postJson("/v1/appointments/{$id}/cancel", [], $this->bearer($doctor['token']))->assertStatus(403);
        $this->postJson("/v1/appointments/{$id}/cancel", [], $this->bearer($this->admin()['token']))->assertStatus(403);
        $this->postJson('/v1/appointments/'.Ids::new().'/cancel', [], $this->bearer($patient['token']))->assertStatus(404);
    }

    public function test_cancel_honors_idempotency_keys(): void
    {
        $patient = $this->patient();
        $id = $this->book($patient['token'], $this->slot($this->doctor()['id'])->id)->json('id');
        $headers = $this->bearer($patient['token']) + ['Idempotency-Key' => 'cancel-'.Ids::new()];

        $first = $this->postJson("/v1/appointments/{$id}/cancel", [], $headers)->assertOk();
        $this->postJson("/v1/appointments/{$id}/cancel", [], $headers)
            ->assertOk()->assertHeader('Idempotency-Replayed', 'true')->assertJson($first->json());
    }

    public function test_reschedule_moves_the_booking_in_one_step(): void
    {
        $doctor = $this->doctor();
        $old = $this->slot($doctor['id'], 60);
        $new = $this->slot($this->doctor()['id'], 180);
        $patient = $this->patient();
        $id = $this->book($patient['token'], $old->id)->json('id');

        $response = $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => $new->id], $this->bearer($patient['token']));

        $response->assertOk()
            ->assertJsonPath('cancelled.id', $id)
            ->assertJsonPath('cancelled.status', 'cancelled')
            ->assertJsonPath('booked.status', 'active')
            ->assertJsonPath('booked.slot.id', $new->id);
        $this->assertSame(0, $this->activeAppointmentsForSlot($old->id));
        $this->assertSame(1, $this->activeAppointmentsForSlot($new->id));
        $this->assertSame(1, DB::table('appointments')->where('patient_id', $patient['id'])->where('status', 'active')->count());
    }

    public function test_rescheduling_to_a_taken_slot_is_409_and_the_original_stays_active(): void
    {
        $doctor = $this->doctor();
        $mine = $this->slot($doctor['id'], 60);
        $taken = $this->slot($doctor['id'], 120);
        $this->book($this->patient()['token'], $taken->id)->assertCreated();
        $patient = $this->patient();
        $id = $this->book($patient['token'], $mine->id)->json('id');

        $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => $taken->id], $this->bearer($patient['token']))
            ->assertStatus(409)->assertJsonPath('code', 'SLOT_ALREADY_BOOKED');

        $this->getJson("/v1/appointments/{$id}", $this->bearer($patient['token']))->assertJsonPath('status', 'active');
        $this->assertSame(1, $this->activeAppointmentsForSlot($mine->id));
    }

    public function test_rescheduling_into_a_conflict_with_another_appointment_is_409(): void
    {
        $patient = $this->patient();
        $a = $this->slot($this->doctor()['id'], 60, 30);
        $b = $this->slot($this->doctor()['id'], 180, 30);
        $overlapsB = $this->slot($this->doctor()['id'], 190, 30);
        $overlapsA = $this->slot($this->doctor()['id'], 70, 30);
        $idA = $this->book($patient['token'], $a->id)->json('id');
        $this->book($patient['token'], $b->id)->assertCreated();
        $headers = $this->bearer($patient['token']);

        $this->postJson("/v1/appointments/{$idA}/reschedule", ['slotId' => $overlapsB->id], $headers)
            ->assertStatus(409)->assertJsonPath('code', 'PATIENT_TIME_CONFLICT');
        $this->getJson("/v1/appointments/{$idA}", $headers)->assertJsonPath('status', 'active');

        // Overlapping only the appointment being replaced is fine.
        $this->postJson("/v1/appointments/{$idA}/reschedule", ['slotId' => $overlapsA->id], $headers)->assertOk();
    }

    public function test_same_slot_past_cancelled_and_missing_targets(): void
    {
        $patient = $this->patient();
        $headers = $this->bearer($patient['token']);
        $doctorId = $this->doctor()['id'];
        $slot = $this->slot($doctorId, 60);
        $soon = $this->slot($doctorId, 5);
        $id = $this->book($patient['token'], $slot->id)->json('id');

        $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => $slot->id], $headers)
            ->assertStatus(422)->assertJsonPath('code', 'RESCHEDULE_SAME_SLOT');
        $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => Ids::new()], $headers)
            ->assertStatus(404)->assertJsonPath('code', 'SLOT_NOT_FOUND');
        $this->clock->advanceSeconds(Duration::minutes(5));
        $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => $soon->id], $headers)
            ->assertStatus(422)->assertJsonPath('code', 'SLOT_IN_PAST');
        $this->postJson("/v1/appointments/{$id}/cancel", [], $headers)->assertOk();
        $this->postJson("/v1/appointments/{$id}/reschedule", ['slotId' => $this->slot($doctorId, 300)->id], $headers)
            ->assertStatus(409)->assertJsonPath('code', 'APPOINTMENT_NOT_ACTIVE');
    }
}
