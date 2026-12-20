<?php

namespace Tests\Feature;

use App\Infrastructure\Constants\UserRole;
use App\Support\Time\Duration;
use Firebase\JWT\JWT;

/** User Story 2: every endpoint enforces roles and ownership (SC-003). */
final class AccessControlTest extends FeatureTestCase
{
    public function test_a_request_without_a_token_is_401(): void
    {
        foreach (['/v1/doctors', '/v1/appointments', '/v1/specialties', '/v1/slots'] as $uri) {
            $this->getJson($uri)->assertStatus(401)->assertJsonPath('code', 'AUTHENTICATION_REQUIRED');
        }
        $this->postJson('/v1/appointments', ['slotId' => 'x'])->assertStatus(401);
    }

    public function test_tampered_malformed_and_wrongly_signed_tokens_are_401(): void
    {
        $patient = $this->patient();
        $tampered = substr($patient['token'], 0, -3).'abc';
        $forged = JWT::encode(['sub' => $patient['id'], 'role' => 'admin', 'iat' => time(), 'exp' => time() + 600], str_repeat('k', 40), 'HS256');

        foreach ([$tampered, 'not-a-jwt', $forged] as $token) {
            $this->getJson('/v1/doctors', $this->bearer($token))->assertStatus(401)->assertJsonPath('code', 'AUTHENTICATION_REQUIRED');
        }
        $this->getJson('/v1/doctors', ['Authorization' => 'Basic abc'])->assertStatus(401);
    }

    public function test_an_expired_access_token_is_401(): void
    {
        $patient = $this->patient();
        $this->getJson('/v1/doctors', $this->bearer($patient['token']))->assertOk();

        $this->clock->advanceSeconds(Duration::minutes(15) + 1);

        $this->getJson('/v1/doctors', $this->bearer($patient['token']))->assertStatus(401);
    }

    public function test_a_patient_calling_doctor_only_and_admin_only_endpoints_gets_403(): void
    {
        $patient = $this->patient();
        $headers = $this->bearer($patient['token']);

        $this->postJson('/v1/slots', ['startsAt' => '2030-01-01T09:00:00Z', 'endsAt' => '2030-01-01T09:30:00Z'], $headers)
            ->assertStatus(403)->assertJsonPath('code', 'INSUFFICIENT_ROLE');
        $this->postJson('/v1/specialties', ['name' => 'Cardiology'], $headers)->assertStatus(403);
        $this->postJson('/v1/doctors', [], $headers)->assertStatus(403);
        $this->getJson('/v1/slots', $headers)->assertStatus(403);
    }

    public function test_doctors_and_admins_cannot_book(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);

        $this->book($doctor['token'], $slot->id)->assertStatus(403);
        $this->book($this->admin()['token'], $slot->id)->assertStatus(403);
    }

    public function test_patient_a_never_sees_or_changes_patient_bs_appointment(): void
    {
        $doctor = $this->doctor();
        $slot = $this->slot($doctor['id']);
        $other = $this->slot($doctor['id'], 120);
        $patientB = $this->patient();
        $appointmentId = $this->book($patientB['token'], $slot->id)->assertCreated()->json('id');
        $patientA = $this->patient();
        $headers = $this->bearer($patientA['token']);

        foreach ([
            $this->getJson("/v1/appointments/{$appointmentId}", $headers),
            $this->postJson("/v1/appointments/{$appointmentId}/cancel", [], $headers),
            $this->postJson("/v1/appointments/{$appointmentId}/reschedule", ['slotId' => $other->id], $headers),
        ] as $response) {
            $response->assertStatus(404)->assertJsonPath('code', 'APPOINTMENT_NOT_FOUND');
            $this->assertStringNotContainsString($patientB['email'], $response->getContent());
            $this->assertStringNotContainsString($slot->id, $response->getContent());
        }
        $this->assertSame(1, $this->activeAppointmentsForSlot($slot->id));
    }

    public function test_doctor_x_cannot_delete_doctor_ys_slot(): void
    {
        $doctorX = $this->doctor();
        $doctorY = $this->doctor();
        $slot = $this->slot($doctorY['id']);

        $this->deleteJson("/v1/slots/{$slot->id}", [], $this->bearer($doctorX['token']))
            ->assertStatus(404)->assertJsonPath('code', 'SLOT_NOT_FOUND');
        $this->assertDatabaseHas('slots', ['id' => $slot->id, 'deleted_at' => null]);
    }

    public function test_a_doctor_sees_appointments_on_their_slots_only(): void
    {
        $doctorX = $this->doctor();
        $doctorY = $this->doctor();
        $appointmentId = $this->book($this->patient()['token'], $this->slot($doctorY['id'])->id)->json('id');

        $this->getJson("/v1/appointments/{$appointmentId}", $this->bearer($doctorX['token']))->assertStatus(404);
        $this->getJson("/v1/appointments/{$appointmentId}", $this->bearer($doctorY['token']))
            ->assertOk()->assertJsonPath('patient.email', fn (string $e): bool => str_contains($e, '@'));
    }

    public function test_an_admin_can_read_any_appointment(): void
    {
        $appointmentId = $this->book($this->patient()['token'], $this->slot($this->doctor()['id'])->id)->json('id');

        $this->getJson("/v1/appointments/{$appointmentId}", $this->bearer($this->admin()['token']))
            ->assertOk()->assertJsonPath('id', $appointmentId);
    }

    public function test_a_token_for_an_unknown_role_is_rejected(): void
    {
        $token = JWT::encode(
            ['sub' => '01a293f2-6a1d-7ce5-aa3d-a17a817da304', 'role' => 'superuser', 'iat' => time(), 'exp' => time() + 600],
            (string) getenv('AUTH_ACCESS_TOKEN_SECRET'),
            'HS256',
        );

        $this->getJson('/v1/doctors', $this->bearer($token))->assertStatus(401);
        $this->assertNotSame('', $this->tokenFor($this->patient()['id'], UserRole::Patient));
    }
}
