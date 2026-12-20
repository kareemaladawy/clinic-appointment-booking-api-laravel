<?php

namespace Tests\Feature;

use App\Infrastructure\Database\Ids;
use Illuminate\Support\Facades\DB;

/** User Stories 3 and 5 (doctor part). */
final class DoctorsTest extends FeatureTestCase
{
    public function test_an_admin_creates_a_doctor_who_can_log_in_with_the_doctor_role(): void
    {
        $specialtyId = $this->specialty('Cardiology');

        $response = $this->postJson('/v1/doctors', [
            'email' => 'Dr.Who@Clinic.test',
            'password' => 'initial-password',
            'displayName' => 'Dr. Who',
            'specialtyId' => $specialtyId,
        ], $this->bearer($this->admin()['token']));

        $response->assertCreated()
            ->assertJsonPath('displayName', 'Dr. Who')
            ->assertJsonPath('slug', 'dr-who')
            ->assertJsonPath('specialty.id', $specialtyId)
            ->assertJsonPath('specialty.name', 'Cardiology');
        $login = $this->postJson('/v1/auth/login', ['email' => 'dr.who@clinic.test', 'password' => 'initial-password'])->assertOk();
        $this->getJson('/v1/slots', $this->bearer((string) $login->json('accessToken')))->assertOk();
    }

    public function test_slugs_get_a_suffix_on_collision(): void
    {
        $admin = $this->bearer($this->admin()['token']);
        $specialtyId = $this->specialty();
        $create = fn (string $email) => $this->postJson('/v1/doctors', [
            'email' => $email, 'password' => 'initial-password', 'displayName' => 'Anna Lee', 'specialtyId' => $specialtyId,
        ], $admin);

        $create('anna1@clinic.test')->assertJsonPath('slug', 'anna-lee');
        $create('anna2@clinic.test')->assertJsonPath('slug', 'anna-lee-2');
        $create('anna3@clinic.test')->assertJsonPath('slug', 'anna-lee-3');
    }

    public function test_an_unknown_specialty_is_422_naming_the_field(): void
    {
        $this->postJson('/v1/doctors', [
            'email' => 'x@clinic.test', 'password' => 'initial-password', 'displayName' => 'X', 'specialtyId' => Ids::new(),
        ], $this->bearer($this->admin()['token']))
            ->assertStatus(422)->assertJsonPath('code', 'UNKNOWN_SPECIALTY')->assertJsonPath('details.0.field', 'specialtyId');
        $this->assertDatabaseMissing('users', ['email' => 'x@clinic.test']);
    }

    public function test_creating_a_doctor_with_a_taken_email_creates_nothing(): void
    {
        $existing = $this->patient('taken@clinic.test');
        $usersBefore = DB::table('users')->count();

        $this->postJson('/v1/doctors', [
            'email' => 'taken@clinic.test', 'password' => 'initial-password', 'displayName' => 'X', 'specialtyId' => $this->specialty(),
        ], $this->bearer($this->admin()['token']))->assertStatus(409)->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED');

        $this->assertSame($usersBefore + 1, DB::table('users')->count()); // + the admin only
        $this->assertDatabaseMissing('doctors', ['user_id' => $existing['id']]);
    }

    public function test_an_admin_updates_display_name_and_specialty(): void
    {
        $doctor = $this->doctor();
        $newSpecialty = $this->specialty('Pediatrics');
        $admin = $this->bearer($this->admin()['token']);

        $this->patchJson("/v1/doctors/{$doctor['id']}", ['displayName' => 'Dr. Renamed', 'specialtyId' => $newSpecialty], $admin)
            ->assertOk()->assertJsonPath('displayName', 'Dr. Renamed')->assertJsonPath('specialty.name', 'Pediatrics');
        $this->getJson("/v1/doctors?specialtyId={$newSpecialty}", $this->bearer($this->patient()['token']))
            ->assertJsonPath('data.0.displayName', 'Dr. Renamed');

        $this->patchJson("/v1/doctors/{$doctor['id']}", [], $admin)->assertStatus(400);
        $this->patchJson('/v1/doctors/'.Ids::new(), ['displayName' => 'Nobody'], $admin)->assertStatus(404)->assertJsonPath('code', 'DOCTOR_NOT_FOUND');
        $this->patchJson("/v1/doctors/{$doctor['id']}", ['specialtyId' => Ids::new()], $admin)->assertStatus(422);
    }

    public function test_get_one_doctor_and_unknown_or_malformed_ids(): void
    {
        $doctor = $this->doctor(null, 'Dr. Visible');
        $headers = $this->bearer($this->patient()['token']);

        $this->getJson("/v1/doctors/{$doctor['id']}", $headers)->assertOk()->assertJsonPath('displayName', 'Dr. Visible');
        $this->getJson('/v1/doctors/'.Ids::new(), $headers)->assertStatus(404)->assertJsonPath('code', 'DOCTOR_NOT_FOUND');
        $this->getJson('/v1/doctors/12345', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'doctorId');
    }

    public function test_listing_filters_by_specialty(): void
    {
        $cardio = $this->specialty('Cardiology');
        $derma = $this->specialty('Dermatology');
        $this->doctor($cardio, 'Dr. Heart');
        $this->doctor($derma, 'Dr. Skin');
        $this->doctor($cardio, 'Dr. Pulse');

        $response = $this->getJson("/v1/doctors?specialtyId={$cardio}", $this->bearer($this->patient()['token']))->assertOk();

        $this->assertSame(['Dr. Heart', 'Dr. Pulse'], array_column($response->json('data'), 'displayName'));
    }

    public function test_page_size_is_clamped_to_the_maximum_with_metadata(): void
    {
        $specialtyId = $this->specialty();
        $rows = [];
        $users = [];
        for ($i = 0; $i < 105; $i++) {
            $id = Ids::new();
            $users[] = ['id' => $id, 'email' => "bulk{$i}@clinic.test", 'password_hash' => 'x', 'role' => 'doctor'];
            $rows[] = ['user_id' => $id, 'specialty_id' => $specialtyId, 'display_name' => sprintf('Dr. %03d', $i), 'slug' => "dr-{$i}"];
        }
        DB::table('users')->insert($users);
        DB::table('doctors')->insert($rows);

        $response = $this->getJson('/v1/doctors?size=1000', $this->bearer($this->patient()['token']))->assertOk();

        $this->assertCount(100, $response->json('data'));
        $response->assertJsonPath('page.size', 100)->assertJsonPath('page.hasMore', true);
        $this->assertIsString($response->json('page.nextCursor'));
    }

    public function test_cursor_paging_has_no_gaps_or_duplicates_even_when_rows_are_added_before_the_cursor(): void
    {
        $specialtyId = $this->specialty();
        foreach (['B', 'D', 'F', 'H', 'J'] as $letter) {
            $this->doctor($specialtyId, "Dr. {$letter}");
        }
        $headers = $this->bearer($this->patient()['token']);

        $page1 = $this->getJson('/v1/doctors?size=2', $headers)->json();
        $this->doctor($specialtyId, 'Dr. A'); // sorts before the cursor position
        $page2 = $this->getJson('/v1/doctors?size=2&cursor='.$page1['page']['nextCursor'], $headers)->json();
        $page3 = $this->getJson('/v1/doctors?size=2&cursor='.$page2['page']['nextCursor'], $headers)->json();

        $names = array_column([...$page1['data'], ...$page2['data'], ...$page3['data']], 'displayName');
        $this->assertSame(['Dr. B', 'Dr. D', 'Dr. F', 'Dr. H', 'Dr. J'], $names);
        $this->assertFalse($page3['page']['hasMore']);
    }

    public function test_tampered_malformed_and_mismatched_cursors_are_400_naming_cursor(): void
    {
        $specialtyId = $this->specialty();
        $this->doctor($specialtyId);
        $this->doctor($specialtyId);
        $headers = $this->bearer($this->patient()['token']);
        $cursor = (string) $this->getJson('/v1/doctors?size=1', $headers)->json('page.nextCursor');

        [$payload, $signature] = explode('.', $cursor);
        foreach ([
            '/v1/doctors?cursor=garbage',
            '/v1/doctors?cursor='.$payload.'.'.strrev($signature),
            '/v1/doctors?cursor='.$cursor.'&specialtyId='.$specialtyId, // different filters
        ] as $uri) {
            $this->getJson($uri, $headers)
                ->assertStatus(400)->assertJsonPath('code', 'INVALID_CURSOR')->assertJsonPath('details.0.field', 'cursor');
        }
    }

    public function test_unknown_filter_fields_and_bad_sizes_are_rejected(): void
    {
        $headers = $this->bearer($this->patient()['token']);

        $this->getJson('/v1/doctors?sort=name', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'sort');
        $this->getJson('/v1/doctors?size=0', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'size');
        $this->getJson('/v1/doctors?specialtyId=nope', $headers)->assertStatus(400)->assertJsonPath('details.0.field', 'specialtyId');
    }
}
