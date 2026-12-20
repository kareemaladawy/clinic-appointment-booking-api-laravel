<?php

namespace App\Infrastructure\Auth;

use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Short-lived HS256 access JWTs carrying `sub` (user id), `role`, `iat` and `exp` (research B6).
 * Verification pins the algorithm, so `alg: none` and key-confusion tokens are rejected.
 */
final class AccessTokenService
{
    public const ALGORITHM = 'HS256';

    public function __construct(
        private readonly AppConfig $config,
        private readonly Clock $clock,
    ) {}

    public function issue(string $userId, UserRole $role): AccessToken
    {
        $now = $this->clock->now()->getTimestamp();
        $ttl = $this->config->accessTokenTtlSeconds();
        $token = JWT::encode(
            ['sub' => $userId, 'role' => $role->value, 'iat' => $now, 'exp' => $now + $ttl],
            $this->config->accessTokenSecret(),
            self::ALGORITHM,
        );

        return new AccessToken($token, $ttl);
    }

    /** @throws AppException 401 AUTHENTICATION_REQUIRED for missing, expired, tampered or malformed tokens */
    public function verify(string $token): Principal
    {
        $previousTimestamp = JWT::$timestamp;
        JWT::$timestamp = $this->clock->now()->getTimestamp();
        try {
            $claims = (array) JWT::decode($token, new Key($this->config->accessTokenSecret(), self::ALGORITHM));
        } catch (Throwable) {
            throw self::unauthenticated();
        } finally {
            JWT::$timestamp = $previousTimestamp;
        }

        $sub = $claims['sub'] ?? null;
        $role = is_string($claims['role'] ?? null) ? UserRole::tryFrom($claims['role']) : null;
        if (! is_string($sub) || ! Str::isUuid($sub) || $role === null || ! isset($claims['exp'])) {
            throw self::unauthenticated();
        }

        return new Principal($sub, $role);
    }

    private static function unauthenticated(): AppException
    {
        return new AppException(ErrorCode::AUTHENTICATION_REQUIRED, Response::HTTP_UNAUTHORIZED);
    }
}
