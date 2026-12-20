<?php

namespace Tests\Feature;

use App\Infrastructure\Database\Ids;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Support\Facades\DB;

/** User Story 4: doctors manage their availability. */
final class SlotsTest extends FeatureTestCase
{
    private function at(int $minutesFromNow): string
    {
        return IsoTime::format($this->clock->now()->addSeconds(Duration::minutes($minutesFromNow)));
    }

    public function test_a_doctor_creates_a_future_slot(): void
    {
        $doctor = $this->doctor();

        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(90)], $this->bearer($doctor['token']))
            ->assertCreated()
            ->assertJsonPath('doctorId', $doctor['id'])
            ->assertJsonPath('startsAt', $this->at(60))
            ->assertJsonPath('endsAt', $this->at(90));
    }

    public function test_offsets_are_accepted_and_responses_are_utc(): void
    {
        $doctor = $this->doctor();
        $start = $this->clock->now()->addDay()->setTime(10, 0);

        $this->postJson('/v1/slots', [
            'startsAt' => $start->setTimezone('+02:00')->format('Y-m-d\TH:i:sP'),
            'endsAt' => $start->addSeconds(Duration::minutes(30))->setTimezone('+02:00')->format('Y-m-d\TH:i:sP'),
        ], $this->bearer($doctor['token']))->assertCreated()->assertJsonPath('startsAt', IsoTime::format($start));
    }

    public function test_overlapping_slots_conflict_but_touching_slots_are_allowed(): void
    {
        $doctor = $this->doctor();
        $headers = $this->bearer($doctor['token']);
        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(120)], $headers)->assertCreated();

        $this->postJson('/v1/slots', ['startsAt' => $this->at(90), 'endsAt' => $this->at(150)], $headers)
            ->assertStatus(409)->assertJsonPath('code', 'SLOT_OVERLAP')->assertJsonPath('details.0.field', 'startsAt');
        $this->postJson('/v1/slots', ['startsAt' => $this->at(120), 'endsAt' => $this->at(150)], $headers)->assertCreated();
        // Another doctor may use the same time.
        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(120)], $this->bearer($this->doctor()['token']))->assertCreated();
    }

    public function test_shape_rules_are_400_and_past_slots_are_422(): void
    {
        $headers = $this->bearer($this->doctor()['token']);

        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(60)], $headers)
            ->assertStatus(400)->assertJsonPath('details.0.field', 'endsAt');
        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(63)], $headers)->assertStatus(400);
        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(60 + 8 * 60 + 1)], $headers)->assertStatus(400);
        $this->postJson('/v1/slots', ['startsAt' => '2030-01-01T09:00:00', 'endsAt' => '2030-01-01T09:30:00'], $headers)
            ->assertStatus(400)->assertJsonPath('details.0.field', 'startsAt');
        $this->postJson('/v1/slots', ['startsAt' => $this->at(-30), 'endsAt' => $this->at(0)], $headers)
            ->assertStatus(422)->assertJsonPath('code', 'SLOT_IN_PAST')->assertJsonPath('details.0.field', 'startsAt');
    }

    public function test_deleting_a_free_slot_removes_it_from_free_listings(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);

        $this->deleteJson("/v1/slots/{$slot->id}", [], $this->bearer($doctor['token']))->assertNoContent();

        $this->assertNotNull(DB::table('slots')->where('id', $slot->id)->value('deleted_at'));
        $this->getJson($this->freeSlotsUri($doctor['id']), $this->bearer($this->patient()['token']))->assertJsonCount(0, 'data');
        $this->deleteJson("/v1/slots/{$slot->id}", [], $this->bearer($doctor['token']))->assertStatus(404);
    }

    public function test_a_slot_with_an_active_booking_cannot_be_deleted(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);
        $this->book($this->patient()['token'], $slot->id)->assertCreated();

        $this->deleteJson("/v1/slots/{$slot->id}", [], $this->bearer($doctor['token']))
            ->assertStatus(409)->assertJsonPath('code', 'SLOT_HAS_ACTIVE_BOOKING');
        $this->assertSame(1, $this->activeAppointmentsForSlot($slot->id));
    }

    public function test_a_slot_with_only_cancelled_bookings_can_be_deleted_and_history_stays_viewable(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);
        $patient = $this->patient();
        $appointmentId = $this->book($patient['token'], $slot->id)->json('id');
        $this->postJson("/v1/appointments/{$appointmentId}/cancel", [], $this->bearer($patient['token']))->assertOk();

        $this->deleteJson("/v1/slots/{$slot->id}", [], $this->bearer($doctor['token']))->assertNoContent();

        $this->getJson("/v1/appointments/{$appointmentId}", $this->bearer($patient['token']))
            ->assertOk()->assertJsonPath('status', 'cancelled')->assertJsonPath('slot.id', $slot->id);
    }

    public function test_a_deleted_slot_time_can_be_offered_again(): void
    {
        $doctor = $this->doctor();
        $headers = $this->bearer($doctor['token']);
        $id = $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(90)], $headers)->json('id');
        $this->deleteJson("/v1/slots/{$id}", [], $headers)->assertNoContent();

        $this->postJson('/v1/slots', ['startsAt' => $this->at(60), 'endsAt' => $this->at(90)], $headers)->assertCreated();
    }

    public function test_a_doctor_lists_own_slots_with_booking_state(): void
    {
        $doctor = $this->doctor();
        $free = $this->slot($doctor['id'], 60);
        $booked = $this->slot($doctor['id'], 120);
        $this->slot($this->doctor()['id'], 60); // someone else's
        $appointmentId = $this->book($this->patient()['token'], $booked->id)->json('id');

        $response = $this->getJson('/v1/slots', $this->bearer($doctor['token']))->assertOk();

        $this->assertSame([$free->id, $booked->id], array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.isBooked', false)
            ->assertJsonPath('data.0.appointmentId', null)
            ->assertJsonPath('data.1.isBooked', true)
            ->assertJsonPath('data.1.appointmentId', $appointmentId);
    }

    public function test_a_doctors_doctor_id_filter_only_narrows_their_own_scope(): void
    {
        $doctor = $this->doctor();
        $other = $this->doctor();
        $this->slot($other['id']);

        $this->getJson("/v1/slots?doctorId={$other['id']}", $this->bearer($doctor['token']))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_an_admin_lists_all_slots_and_filters_by_doctor(): void
    {
        $a = $this->doctor();
        $b = $this->doctor();
        $this->slot($a['id']);
        $slotB = $this->slot($b['id'], 90);
        $admin = $this->bearer($this->admin()['token']);

        $this->getJson('/v1/slots', $admin)->assertJsonCount(2, 'data');
        $this->getJson("/v1/slots?doctorId={$b['id']}", $admin)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $slotB->id);
        $this->deleteJson("/v1/slots/{$slotB->id}", [], $admin)->assertStatus(403);
    }

    public function test_unknown_slot_delete_is_404_and_malformed_id_is_400(): void
    {
        $headers = $this->bearer($this->doctor()['token']);

        $this->deleteJson('/v1/slots/'.Ids::new(), [], $headers)->assertStatus(404);
        $this->deleteJson('/v1/slots/abc', [], $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'slotId');
    }

    private function freeSlotsUri(string $doctorId): string
    {
        return "/v1/doctors/{$doctorId}/slots?from=".urlencode($this->at(0)).'&to='.urlencode($this->at(Duration::days(7) / 60));
    }
}
