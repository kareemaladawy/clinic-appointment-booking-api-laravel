<?php

namespace Tests\Unit\Infrastructure;

use App\Infrastructure\Config\EnvSchema;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestConfig;

final class EnvSchemaTest extends TestCase
{
    public function test_a_complete_environment_is_valid(): void
    {
        $this->assertSame([], EnvSchema::validate(TestConfig::validEnv()));
    }

    public function test_every_variable_is_required_and_values_are_never_echoed(): void
    {
        $errors = EnvSchema::validate([]);

        $this->assertCount(count(TestConfig::validEnv()), $errors);
        $env = TestConfig::validEnv();
        unset($env['DB_URL']);
        $this->assertSame([['variable' => 'DB_URL', 'expected' => 'postgres:// URL']], EnvSchema::validate($env));
    }

    public function test_invalid_values_are_reported(): void
    {
        $env = [
            'PASSWORD_HASH_MEMORY_KIB' => '1024',       // below the OWASP floor
            'AUTH_ACCESS_TOKEN_SECRET' => 'short',
            'CORS_ALLOWED_ORIGINS' => 'localhost:5173',
            'AUTH_ACCESS_TOKEN_TTL_SECONDS' => '15m',
            'TRUSTED_PROXIES' => 'not-an-ip',
        ] + TestConfig::validEnv();

        $variables = array_column(EnvSchema::validate($env), 'variable');

        sort($variables);
        $this->assertSame(['AUTH_ACCESS_TOKEN_SECRET', 'AUTH_ACCESS_TOKEN_TTL_SECONDS', 'CORS_ALLOWED_ORIGINS', 'PASSWORD_HASH_MEMORY_KIB', 'TRUSTED_PROXIES'], $variables);
        foreach (EnvSchema::validate($env) as $error) {
            $this->assertStringNotContainsString('short', $error['expected']);
        }
    }

    public function test_the_cursor_secret_must_differ_from_the_access_token_secret(): void
    {
        $env = ['CURSOR_SIGNING_SECRET' => TestConfig::ACCESS_SECRET] + TestConfig::validEnv();

        $this->assertSame(['CURSOR_SIGNING_SECRET'], array_column(EnvSchema::validate($env), 'variable'));
    }

    public function test_proxy_lists_and_cidrs_are_accepted(): void
    {
        foreach (['none', '*', '10.0.0.1', '10.0.0.0/8, 192.168.1.1'] as $value) {
            $this->assertSame([], EnvSchema::validate(['TRUSTED_PROXIES' => $value] + TestConfig::validEnv()), $value);
        }
        $this->assertSame([], EnvSchema::validate(['APP_DEBUG' => '0'] + TestConfig::validEnv()));
    }

    public function test_every_log_channel_is_accepted_and_unknown_ones_are_rejected(): void
    {
        foreach (EnvSchema::LOG_CHANNELS as $channel) {
            $this->assertSame([], EnvSchema::validate(['LOG_CHANNEL' => $channel] + TestConfig::validEnv()), $channel);
        }
        $this->assertSame(['LOG_CHANNEL'], array_column(EnvSchema::validate(['LOG_CHANNEL' => 'daily'] + TestConfig::validEnv()), 'variable'));
    }
}
