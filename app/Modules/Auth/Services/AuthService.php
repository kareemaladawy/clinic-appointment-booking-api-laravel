<?php

namespace App\Modules\Auth\Services;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Auth\PasswordHasher;
use App\Infrastructure\Auth\RefreshTokenFactory;
use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Database\Ids;
use App\Infrastructure\Database\Transactions;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Modules\Auth\Entities\TokenPair;
use App\Modules\Auth\Repositories\RefreshTokensRepository;
use App\Modules\Users\Entities\User;
use App\Modules\Users\Services\UsersService;
use Symfony\Component\HttpFoundation\Response;

class AuthService
{
    public function __construct(
        private readonly UsersService $users,
        private readonly PasswordHasher $hasher,
        private readonly AccessTokenService $accessTokens,
        private readonly RefreshTokenFactory $refreshTokenFactory,
        private readonly RefreshTokensRepository $refreshTokens,
        private readonly Transactions $transactions,
        private readonly Clock $clock,
        private readonly AppConfig $config,
    ) {}

    public function register(string $email, string $password): User
    {
        return $this->users->create($email, $password, UserRole::Patient);
    }

    /**
     * Unknown email and wrong password are indistinguishable: same status, code and message,
     * and both run one argon2 verify (FR-007).
     */
    public function login(string $email, string $password): TokenPair
    {
        $credentials = $this->users->findCredentialsByEmail($email);
        if ($credentials === null) {
            $this->hasher->verifyAgainstDummy($password);
            throw self::invalidCredentials();
        }
        if (! $this->hasher->verify($password, $credentials->passwordHash)) {
            throw self::invalidCredentials();
        }

        return $this->issuePair($credentials->id, $credentials->role);
    }

    /** Rotation: the used token is revoked and a new pair issued, atomically (FR-005). */
    public function refresh(string $refreshToken): TokenPair
    {
        return $this->transactions->run(function () use ($refreshToken): TokenPair {
            $userId = $this->refreshTokens->revokeLive($this->refreshTokenFactory->hashHex($refreshToken), $this->clock->now());
            $user = $userId === null ? null : $this->users->findById($userId);
            if ($user === null) {
                throw new AppException(ErrorCode::INVALID_REFRESH_TOKEN, Response::HTTP_UNAUTHORIZED);
            }

            return $this->issuePair($user->id, $user->role);
        });
    }

    /** Always succeeds, so logout reveals nothing about the token (FR-006). */
    public function logout(string $refreshToken): void
    {
        $this->refreshTokens->revokeLive($this->refreshTokenFactory->hashHex($refreshToken), $this->clock->now());
    }

    private function issuePair(string $userId, UserRole $role): TokenPair
    {
        $access = $this->accessTokens->issue($userId, $role);
        $refresh = $this->refreshTokenFactory->generate();
        $expiresAt = $this->clock->now()->addSeconds($this->config->refreshTokenTtlSeconds());
        $this->refreshTokens->insert(Ids::new(), $userId, $refresh['hashHex'], $expiresAt);

        return new TokenPair($access->token, $access->expiresInSeconds, $refresh['plain'], $expiresAt);
    }

    private static function invalidCredentials(): AppException
    {
        return new AppException(ErrorCode::INVALID_CREDENTIALS, Response::HTTP_UNAUTHORIZED);
    }
}
