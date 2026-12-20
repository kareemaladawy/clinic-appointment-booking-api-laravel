<?php

namespace Tests\Feature;

use App\Infrastructure\Constants\Infrastructure;

/** Foundation behavior: health probes, correlation ids, security headers and the error envelope. */
final class HealthAndErrorsTest extends FeatureTestCase
{
    public function test_liveness_and_readiness_report_each_dependency(): void
    {
        $this->getJson('/health/live')->assertOk()->assertJsonPath('status', 'ok');

        $this->getJson('/health/ready')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'up')
            ->assertJsonPath('checks.redis.status', 'up')
            ->assertJsonPath('checks.queue.status', 'up');
    }

    public function test_readiness_is_503_when_a_dependency_is_down(): void
    {
        config(['database.redis.'.Infrastructure::REDIS_QUEUE_CONNECTION.'.url' => 'redis://127.0.0.1:1/0']);
        $this->app->forgetInstance('redis');

        $this->getJson('/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('checks.queue.status', 'down')
            ->assertJsonPath('checks.database.status', 'up');
    }

    public function test_correlation_id_is_accepted_or_generated_and_returned_in_errors(): void
    {
        $this->getJson('/v1/doctors', ['X-Request-Id' => 'client-trace-123'])
            ->assertStatus(401)
            ->assertHeader('X-Request-Id', 'client-trace-123')
            ->assertJsonPath('correlationId', 'client-trace-123');

        $generated = $this->getJson('/v1/doctors', ['X-Request-Id' => 'bad id with spaces']);
        $id = (string) $generated->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $id);
        $generated->assertJsonPath('correlationId', $id);
    }

    public function test_security_headers_are_set(): void
    {
        $this->getJson('/health/live')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_cors_allows_only_configured_origins(): void
    {
        $allowed = $this->call('OPTIONS', '/v1/doctors', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertSame('http://localhost:5173', $allowed->headers->get('Access-Control-Allow-Origin'));

        $denied = $this->call('OPTIONS', '/v1/doctors', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        // A foreign origin is never echoed back (with one allowed origin the header is that fixed
        // origin, which browsers reject for any other caller).
        $this->assertNotSame('https://evil.example', $denied->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $denied->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_unknown_routes_and_methods_use_the_envelope(): void
    {
        $this->getJson('/v1/nothing-here')->assertStatus(404)->assertJsonPath('code', 'ROUTE_NOT_FOUND');
        $this->putJson('/v1/auth/login')->assertStatus(405)->assertJsonPath('code', 'METHOD_NOT_ALLOWED');
    }

    public function test_malformed_json_and_oversized_bodies(): void
    {
        $this->call('POST', '/v1/auth/login', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{"email":')
            ->assertStatus(400)->assertJsonPath('code', 'MALFORMED_REQUEST_BODY');

        $this->postJson('/v1/auth/register', ['email' => 'a@b.co', 'password' => str_repeat('x', Infrastructure::MAX_BODY_BYTES)])
            ->assertStatus(413)->assertJsonPath('code', 'PAYLOAD_TOO_LARGE');
    }

    public function test_server_errors_never_leak_internals(): void
    {
        config(['database.connections.'.Infrastructure::DB_CONNECTION.'.search_path' => 'nonexistent_schema']);
        $this->app['db']->purge(Infrastructure::DB_CONNECTION);

        $response = $this->postJson('/v1/auth/login', ['email' => 'a@b.co', 'password' => 'whatever']);

        $response->assertStatus(500)->assertJsonPath('code', 'INTERNAL_ERROR')->assertJsonPath('message', 'An unexpected error occurred');
        $this->assertStringNotContainsStringIgnoringCase('select', $response->getContent());
        $this->assertStringNotContainsString('.php', $response->getContent());
    }
}
