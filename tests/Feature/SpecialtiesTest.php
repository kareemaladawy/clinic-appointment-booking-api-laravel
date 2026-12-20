<?php

namespace Tests\Feature;

final class SpecialtiesTest extends FeatureTestCase
{
    public function test_an_admin_creates_a_specialty_and_duplicates_conflict_case_insensitively(): void
    {
        $admin = $this->bearer($this->admin()['token']);

        $this->postJson('/v1/specialties', ['name' => 'Cardiology'], $admin)
            ->assertCreated()->assertJsonPath('name', 'Cardiology')->assertJsonStructure(['id', 'name']);
        $this->postJson('/v1/specialties', ['name' => 'cardiology'], $admin)
            ->assertStatus(409)->assertJsonPath('code', 'SPECIALTY_NAME_TAKEN')->assertJsonPath('details.0.field', 'name');
    }

    public function test_name_is_validated(): void
    {
        $admin = $this->bearer($this->admin()['token']);

        $this->postJson('/v1/specialties', ['name' => ''], $admin)->assertStatus(400)->assertJsonPath('details.0.field', 'name');
        $this->postJson('/v1/specialties', ['name' => str_repeat('a', 101)], $admin)->assertStatus(400);
    }

    public function test_any_user_lists_specialties_sorted_by_name_with_cursor_paging(): void
    {
        foreach (['Neurology', 'Cardiology', 'Dermatology'] as $name) {
            $this->specialty($name);
        }
        $headers = $this->bearer($this->patient()['token']);

        $first = $this->getJson('/v1/specialties?size=2', $headers)->assertOk();
        $this->assertSame(['Cardiology', 'Dermatology'], array_column($first->json('data'), 'name'));
        $first->assertJsonPath('page.size', 2)->assertJsonPath('page.hasMore', true);

        $second = $this->getJson('/v1/specialties?size=2&cursor='.$first->json('page.nextCursor'), $headers)->assertOk();
        $this->assertSame(['Neurology'], array_column($second->json('data'), 'name'));
        $second->assertJsonPath('page.hasMore', false)->assertJsonPath('page.nextCursor', null);
    }
}
