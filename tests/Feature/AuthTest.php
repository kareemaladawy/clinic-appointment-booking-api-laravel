<?php

namespace Tests\Feature;

use App\Support\Time\Duration;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;

/** User Story 1: register, log in and keep a session. */
final class AuthTest extends FeatureTestCase
{
    public function test_register_creates_a_patient_and_never_returns_the_hash(): void
    {
        $response = $this->postJson('/v1/auth/register', ['email' => '  New.Patient@Example.COM ', 'password' => 'long-enough-1']);

        $response->assertCreated()
            ->assertJsonPath('email', 'new.patient@example.com')
            ->assertJsonPath('role', 'patient')
            ->assertJsonMissingPath('password')
            ->assertJsonMissingPath('passwordHash');
        $this->assertStringNotContainsString('argon2', $response->getContent());
        $this->assertStringStartsWith('$argon2id$', (string) DB::table('users')->where('email', 'new.patient@example.com')->value('password_hash'));
    }

    public function test_register_with_a_taken_email_is_a_conflict_case_insensitively(): void
    {
        $this->patient('taken@example.com');

        $this->postJson('/v1/auth/register', ['email' => 'TAKEN@example.com', 'password' => 'long-enough-1'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED')
            ->assertJsonPath('details.0.field', 'email');
    }

    public function test_register_validation_names_every_invalid_field(): void
    {
        $this->postJson('/v1/auth/register', ['email' => 'not-an-email', 'password' => 'short'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('details.0.field', 'email')
            ->assertJsonPath('details.1.field', 'password');

        $this->postJson('/v1/auth/register', ['email' => 'a@b.co', 'password' => str_repeat('x', 73)])
            ->assertStatus(400)
            ->assertJsonPath('details.0.field', 'password');
    }

    public function test_register_rejects_unknown_fields(): void
    {
        $this->postJson('/v1/auth/register', ['email' => 'a@b.co', 'password' => 'long-enough-1', 'role' => 'admin'])
            ->assertStatus(400)
            ->assertJsonPath('details.0.field', 'role');
    }

    public function test_login_returns_an_access_token_that_decodes_to_the_user_and_role(): void
    {
        $patient = $this->patient();

        $response = $this->postJson('/v1/auth/login', ['email' => strtoupper($patient['email']), 'password' => self::PASSWORD]);

        $response->assertOk()
            ->assertJsonPath('tokenType', 'Bearer')
            ->assertJsonPath('accessTokenExpiresIn', Duration::minutes(15));
        $claims = (array) JWT::decode(
            (string) $response->json('accessToken'),
            new Key((string) getenv('AUTH_ACCESS_TOKEN_SECRET'), 'HS256'),
        );
        $this->assertSame($patient['id'], $claims['sub']);
        $this->assertSame('patient', $claims['role']);
        $this->assertSame(Duration::minutes(15), $claims['exp'] - $claims['iat']);
        $this->assertNotEmpty($response->json('refreshToken'));
    }

    public function test_wrong_password_and_unknown_email_are_indistinguishable(): void
    {
        $patient = $this->patient();

        $wrong = $this->postJson('/v1/auth/login', ['email' => $patient['email'], 'password' => 'wrong-password']);
        $unknown = $this->postJson('/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);

        $wrong->assertStatus(401)->assertJsonPath('code', 'INVALID_CREDENTIALS');
        $unknown->assertStatus(401)->assertJsonPath('code', 'INVALID_CREDENTIALS');
        $strip = fn (array $body): array => array_diff_key($body, ['correlationId' => true]);
        $this->assertSame($strip($wrong->json()), $strip($unknown->json()));
    }

    public function test_refresh_rotates_the_token_and_the_old_one_stops_working(): void
    {
        $patient = $this->patient();
        $first = $this->postJson('/v1/auth/login', ['email' => $patient['email'], 'password' => self::PASSWORD])->json();

        $second = $this->postJson('/v1/auth/refresh', ['refreshToken' => $first['refreshToken']]);

        $second->assertOk();
        $this->assertNotSame($first['refreshToken'], $second->json('refreshToken'));
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $first['refreshToken']])
            ->assertStatus(401)
            ->assertJsonPath('code', 'INVALID_REFRESH_TOKEN');
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $second->json('refreshToken')])->assertOk();
    }

    public function test_logout_revokes_the_refresh_token_and_always_returns_204(): void
    {
        $patient = $this->patient();
        $pair = $this->postJson('/v1/auth/login', ['email' => $patient['email'], 'password' => self::PASSWORD])->json();

        $this->postJson('/v1/auth/logout', ['refreshToken' => $pair['refreshToken']])->assertNoContent();
        $this->postJson('/v1/auth/logout', ['refreshToken' => 'never-issued'])->assertNoContent();
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $pair['refreshToken']])->assertStatus(401);
    }

    public function test_expired_and_unknown_refresh_tokens_are_rejected(): void
    {
        $patient = $this->patient();
        $pair = $this->postJson('/v1/auth/login', ['email' => $patient['email'], 'password' => self::PASSWORD])->json();

        $this->postJson('/v1/auth/refresh', ['refreshToken' => 'garbage'])->assertStatus(401)->assertJsonPath('code', 'INVALID_REFRESH_TOKEN');
        $this->clock->advanceSeconds(Duration::days(15));
        $this->postJson('/v1/auth/refresh', ['refreshToken' => $pair['refreshToken']])->assertStatus(401);
    }

    public function test_refresh_tokens_are_stored_only_as_hashes(): void
    {
        $patient = $this->patient();
        $pair = $this->postJson('/v1/auth/login', ['email' => $patient['email'], 'password' => self::PASSWORD])->json();

        $stored = DB::table('refresh_tokens')->where('user_id', $patient['id'])->selectRaw("encode(token_hash, 'hex') AS h")->value('h');
        $this->assertSame(hash('sha256', $pair['refreshToken']), $stored);
    }
}
