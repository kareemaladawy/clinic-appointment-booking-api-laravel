<?php

namespace Tests\Unit\Infrastructure;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Auth\RefreshTokenFactory;
use App\Infrastructure\Auth\RoleCheck;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Support\Time\Duration;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\TestConfig;

/** Token expiry and the role check helper (FR-046). */
final class AuthPrimitivesTest extends TestCase
{
    private const USER_ID = '01a293f2-6a1d-7ce5-aa3d-a17a817da304';

    public function test_the_role_check_denies_by_default(): void
    {
        $this->assertTrue(RoleCheck::allows(UserRole::Admin, [UserRole::Admin]));
        $this->assertTrue(RoleCheck::allows(UserRole::Doctor, [UserRole::Patient, UserRole::Doctor]));
        $this->assertFalse(RoleCheck::allows(UserRole::Patient, [UserRole::Doctor, UserRole::Admin]));
        $this->assertFalse(RoleCheck::allows(UserRole::Admin, []));
    }

    public function test_an_access_token_carries_user_and_role_and_expires_after_its_ttl(): void
    {
        $clock = new FrozenClock;
        $tokens = new AccessTokenService(TestConfig::make(), $clock);
        $issued = $tokens->issue(self::USER_ID, UserRole::Doctor);

        $principal = $tokens->verify($issued->token);
        $this->assertSame(self::USER_ID, $principal->userId);
        $this->assertSame(UserRole::Doctor, $principal->role);
        $this->assertSame(Duration::minutes(15), $issued->expiresInSeconds);

        $clock->advanceSeconds(Duration::minutes(15) - 1);
        $tokens->verify($issued->token);

        $clock->advanceSeconds(1);
        $this->assertUnauthenticated(fn () => $tokens->verify($issued->token));
    }

    public function test_tampered_unsigned_and_wrong_key_tokens_are_rejected(): void
    {
        $tokens = new AccessTokenService(TestConfig::make(), new FrozenClock);
        $valid = $tokens->issue(self::USER_ID, UserRole::Patient)->token;
        [$header, $payload, $signature] = explode('.', $valid);
        $adminPayload = rtrim(strtr(base64_encode((string) json_encode(['sub' => self::USER_ID, 'role' => 'admin', 'iat' => time(), 'exp' => time() + 60])), '+/', '-_'), '=');
        $none = rtrim(strtr(base64_encode('{"alg":"none","typ":"JWT"}'), '+/', '-_'), '=').'.'.$payload.'.';

        $this->assertUnauthenticated(fn () => $tokens->verify("{$header}.{$adminPayload}.{$signature}"));
        $this->assertUnauthenticated(fn () => $tokens->verify($none));
        $this->assertUnauthenticated(fn () => $tokens->verify(JWT::encode(['sub' => self::USER_ID, 'role' => 'admin', 'exp' => time() + 60], str_repeat('z', 40), 'HS256')));
        $this->assertUnauthenticated(fn () => $tokens->verify('garbage'));
    }

    public function test_refresh_tokens_are_random_and_hashed(): void
    {
        $factory = new RefreshTokenFactory;
        $a = $factory->generate();
        $b = $factory->generate();

        $this->assertNotSame($a['plain'], $b['plain']);
        $this->assertSame(hash('sha256', $a['plain']), $a['hashHex']);
        $this->assertSame(43, strlen($a['plain'])); // 32 bytes as unpadded base64url
    }

    private function assertUnauthenticated(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected AUTHENTICATION_REQUIRED');
        } catch (AppException $e) {
            $this->assertSame(ErrorCode::AUTHENTICATION_REQUIRED, $e->errorCode);
            $this->assertSame(401, $e->status);
        }
    }
}
