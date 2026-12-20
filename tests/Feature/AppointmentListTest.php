<?php

namespace Tests\Feature;

use App\Support\Time\Duration;
use App\Support\Time\IsoTime;

/** User Story 8: each role sees the right list of appointments. */
final class AppointmentListTest extends FeatureTestCase
{
    /** @var array<string, array{id: string, email: string, token: string}> */
    private array $people = [];

    /** @var array<string, string> appointment ids */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->people = [
            'drX' => $this->doctor(null, 'Dr. X'),
            'drY' => $this->doctor(null, 'Dr. Y'),
            'pA' => $this->patient(),
            'pB' => $this->patient(),
            'admin' => $this->admin(),
        ];
        $this->ids = [
            'A-X' => $this->book($this->people['pA']['token'], $this->slot($this->people['drX']['id'], 60)->id)->json('id'),
            'A-Y' => $this->book($this->people['pA']['token'], $this->slot($this->people['drY']['id'], 120)->id)->json('id'),
            'B-X' => $this->book($this->people['pB']['token'], $this->slot($this->people['drX']['id'], 180)->id)->json('id'),
        ];
    }

    /** @return list<string> */
    private function listIds(string $who, string $query = ''): array
    {
        return array_column($this->getJson('/v1/appointments'.$query, $this->bearer($this->people[$who]['token']))->assertOk()->json('data'), 'id');
    }

    public function test_a_patient_sees_only_their_own(): void
    {
        $this->assertSame([$this->ids['A-X'], $this->ids['A-Y']], $this->listIds('pA'));
        $this->assertSame([$this->ids['B-X']], $this->listIds('pB'));
        // A patientId filter can only narrow a patient's own scope.
        $this->assertSame([], $this->listIds('pA', '?patientId='.$this->people['pB']['id']));
    }

    public function test_a_doctor_sees_bookings_on_their_slots_with_patient_identity(): void
    {
        $this->assertSame([$this->ids['A-X'], $this->ids['B-X']], $this->listIds('drX'));
        $response = $this->getJson('/v1/appointments', $this->bearer($this->people['drX']['token']));
        $response->assertJsonPath('data.0.patient.id', $this->people['pA']['id'])
            ->assertJsonPath('data.0.doctor.displayName', 'Dr. X');
    }

    public function test_an_admin_sees_all_and_filters(): void
    {
        $this->assertCount(3, $this->listIds('admin'));
        $this->assertSame([$this->ids['A-Y']], $this->listIds('admin', '?doctorId='.$this->people['drY']['id']));
        $this->assertSame([$this->ids['B-X']], $this->listIds('admin', '?patientId='.$this->people['pB']['id']));

        $this->postJson("/v1/appointments/{$this->ids['A-X']}/cancel", [], $this->bearer($this->people['pA']['token']))->assertOk();
        $this->assertSame([$this->ids['A-X']], $this->listIds('admin', '?status=cancelled'));
        $this->assertSame([$this->ids['A-Y'], $this->ids['B-X']], $this->listIds('admin', '?status=active'));

        $from = urlencode(IsoTime::format($this->clock->now()->addSeconds(Duration::minutes(100))));
        $to = urlencode(IsoTime::format($this->clock->now()->addSeconds(Duration::minutes(150))));
        $this->assertSame([$this->ids['A-Y']], $this->listIds('admin', "?from={$from}&to={$to}"));
    }

    public function test_sorting_descending_and_paging(): void
    {
        $this->assertSame([$this->ids['B-X'], $this->ids['A-Y'], $this->ids['A-X']], $this->listIds('admin', '?sort=-startsAt'));

        $headers = $this->bearer($this->people['admin']['token']);
        $page1 = $this->getJson('/v1/appointments?sort=-startsAt&size=2', $headers)->json();
        $page2 = $this->getJson('/v1/appointments?sort=-startsAt&size=2&cursor='.$page1['page']['nextCursor'], $headers)->json();
        $this->assertSame([$this->ids['A-X']], array_column($page2['data'], 'id'));
        // The cursor is bound to the sort.
        $this->getJson('/v1/appointments?sort=startsAt&size=2&cursor='.$page1['page']['nextCursor'], $headers)->assertStatus(400);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $headers = $this->bearer($this->people['admin']['token']);

        $this->getJson('/v1/appointments?status=pending', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'status');
        $this->getJson('/v1/appointments?sort=createdAt', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'sort');
        $this->getJson('/v1/appointments?color=red', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'color');
    }

    public function test_a_single_appointment_includes_doctor_specialty_and_slot(): void
    {
        $this->getJson("/v1/appointments/{$this->ids['A-Y']}", $this->bearer($this->people['pA']['token']))
            ->assertOk()
            ->assertJsonStructure(['id', 'status', 'createdAt', 'cancelledAt', 'slot' => ['id', 'startsAt', 'endsAt'], 'doctor' => ['id', 'displayName', 'specialty' => ['id', 'name']]])
            ->assertJsonMissingPath('patient');
    }
}
