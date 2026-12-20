<?php

namespace Tests\Feature;

/** FR-008: auth endpoints are rate limited in Redis, per IP and (login) per email. */
final class RateLimitTest extends FeatureTestCase
{
    private const LIMIT = 3;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clinic.env.RATE_LIMIT_AUTH_MAX_ATTEMPTS' => (string) self::LIMIT]);
    }

    public function test_login_is_limited_per_ip_with_retry_after(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->postJson('/v1/auth/login', ['email' => "user{$i}@example.com", 'password' => 'whatever'])->assertStatus(401);
        }

        $blocked = $this->postJson('/v1/auth/login', ['email' => 'another@example.com', 'password' => 'whatever']);

        $blocked->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');
        $retryAfter = (int) $blocked->headers->get('Retry-After');
        $this->assertGreaterThanOrEqual(1, $retryAfter);
        $this->assertLessThanOrEqual(60, $retryAfter);
    }

    public function test_login_is_limited_per_email_across_ips(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])
                ->postJson('/v1/auth/login', ['email' => 'Target@Example.com', 'password' => 'guess'])->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->postJson('/v1/auth/login', ['email' => 'target@example.com', 'password' => 'guess'])
            ->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.98'])
            ->postJson('/v1/auth/login', ['email' => 'someone-else@example.com', 'password' => 'guess'])
            ->assertStatus(401);
    }

    public function test_register_and_refresh_are_limited(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->postJson('/v1/auth/register', ['email' => 'bad'])->assertStatus(400);
            $this->postJson('/v1/auth/refresh', ['refreshToken' => 'nope'])->assertStatus(401);
        }

        $this->postJson('/v1/auth/register', ['email' => 'bad'])->assertStatus(429);
        $this->postJson('/v1/auth/refresh', ['refreshToken' => 'nope'])->assertStatus(429);
    }

    public function test_x_forwarded_for_is_ignored_when_no_proxy_is_trusted(): void
    {
        for ($i = 0; $i < self::LIMIT; $i++) {
            $this->postJson('/v1/auth/register', ['email' => 'bad'], ['X-Forwarded-For' => "203.0.113.{$i}"])->assertStatus(400);
        }

        $this->postJson('/v1/auth/register', ['email' => 'bad'], ['X-Forwarded-For' => '203.0.113.200'])->assertStatus(429);
    }
}
