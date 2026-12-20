<?php

namespace Tests\Feature;

use App\Infrastructure\Database\Ids;
use App\Support\Time\Duration;
use App\Support\Time\IsoTime;
use Illuminate\Support\Facades\DB;

/** User Story 5 (slot part): free future slots of a doctor in a date range. */
final class FreeSlotsTest extends FeatureTestCase
{
    private function uri(string $doctorId, int $fromMinutes, int $toMinutes, string $extra = ''): string
    {
        $from = IsoTime::format($this->clock->now()->addSeconds(Duration::minutes($fromMinutes)));
        $to = IsoTime::format($this->clock->now()->addSeconds(Duration::minutes($toMinutes)));

        return "/v1/doctors/{$doctorId}/slots?from=".urlencode($from).'&to='.urlencode($to).$extra;
    }

    public function test_only_free_future_live_slots_in_range_are_listed_in_start_order(): void
    {
        $doctor = $this->doctor();
        $later = $this->slot($doctor['id'], 240);
        $soon = $this->slot($doctor['id'], 60);
        $booked = $this->slot($doctor['id'], 120);
        $deleted = $this->slot($doctor['id'], 180);
        $outOfRange = $this->slot($doctor['id'], Duration::days(3) / 60);
        DB::table('slots')->where('id', $deleted->id)->update(['deleted_at' => IsoTime::format($this->clock->now())]);
        $patient = $this->patient();
        $this->book($patient['token'], $booked->id)->assertCreated();
        // A slot that already started: insert it in the past directly.
        $this->clock->advanceSeconds(-Duration::hours(2));
        $past = $this->slot($doctor['id'], 30);
        $this->clock->advanceSeconds(Duration::hours(2));

        $response = $this->getJson($this->uri($doctor['id'], -Duration::days(1) / 60, Duration::days(1) / 60), $this->bearer($patient['token']))->assertOk();

        $ids = array_column($response->json('data'), 'id');
        $this->assertSame([$soon->id, $later->id], $ids);
        $this->assertNotContains($past->id, $ids);
        $this->assertNotContains($outOfRange->id, $ids);
    }

    public function test_a_cancelled_booking_frees_the_slot_again(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);
        $patient = $this->patient();
        $appointmentId = $this->book($patient['token'], $slot->id)->json('id');
        $headers = $this->bearer($patient['token']);
        $this->getJson($this->uri($doctor['id'], 0, 600), $headers)->assertJsonCount(0, 'data');

        $this->postJson("/v1/appointments/{$appointmentId}/cancel", [], $headers)->assertOk();

        $this->getJson($this->uri($doctor['id'], 0, 600), $headers)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $slot->id);
    }

    public function test_range_rules_name_the_invalid_parameter(): void
    {
        $doctor = $this->doctor();
        $headers = $this->bearer($this->patient()['token']);

        $this->getJson($this->uri($doctor['id'], 600, 60), $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'to');
        $this->getJson($this->uri($doctor['id'], 0, Duration::days(32) / 60), $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'to');
        $this->getJson("/v1/doctors/{$doctor['id']}/slots", $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'from');
        $this->getJson($this->uri($doctor['id'], 0, 60, '&page=2'), $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'page');
    }

    public function test_unknown_doctor_is_404(): void
    {
        $this->getJson($this->uri(Ids::new(), 0, 60), $this->bearer($this->patient()['token']))
            ->assertStatus(404)->assertJsonPath('code', 'DOCTOR_NOT_FOUND');
    }

    public function test_paging_through_free_slots(): void
    {
        $doctor = $this->doctor();
        $ids = [];
        foreach ([60, 90, 120, 150, 180] as $m) {
            $ids[] = $this->slot($doctor['id'], $m)->id;
        }
        $headers = $this->bearer($this->patient()['token']);

        $seen = [];
        $cursor = null;
        do {
            $page = $this->getJson($this->uri($doctor['id'], 0, 600, '&size=2'.($cursor ? '&cursor='.$cursor : '')), $headers)->json();
            $seen = [...$seen, ...array_column($page['data'], 'id')];
            $cursor = $page['page']['nextCursor'];
        } while ($cursor !== null);

        $this->assertSame($ids, $seen);
    }
}
