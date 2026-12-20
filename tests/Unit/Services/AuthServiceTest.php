<?php

namespace Tests\Unit\Services;

use App\Infrastructure\Auth\AccessTokenService;
use App\Infrastructure\Auth\PasswordHasher;
use App\Infrastructure\Auth\RefreshTokenFactory;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Modules\Auth\Repositories\RefreshTokensRepository;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Users\Entities\User;
use App\Modules\Users\Entities\UserCredentials;
use App\Modules\Users\Services\UsersService;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;
use Tests\Support\FrozenClock;
use Tests\Support\ImmediateTransactions;
use Tests\Support\TestConfig;

final class AuthServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private const USER_ID = '01a293f2-6a1d-7ce5-aa3d-a17a817da304';

    private UsersService&MockInterface $users;

    private PasswordHasher&MockInterface $hasher;

    private RefreshTokensRepository&MockInterface $tokens;

    private AuthService $service;

    protected function setUp(): void
    {
        $this->users = Mockery::mock(UsersService::class);
        $this->hasher = Mockery::mock(PasswordHasher::class);
        $this->tokens = Mockery::mock(RefreshTokensRepository::class);
        $clock = new FrozenClock;
        $config = TestConfig::make();
        $this->service = new AuthService(
            $this->users,
            $this->hasher,
            new AccessTokenService($config, $clock),
            new RefreshTokenFactory,
            $this->tokens,
            new ImmediateTransactions,
            $clock,
            $config,
        );
    }

    public function test_unknown_email_still_runs_a_hash_compare_and_fails_like_a_wrong_password(): void
    {
        $this->users->shouldReceive('findCredentialsByEmail')->with('nobody@x.test')->andReturnNull();
        $this->hasher->shouldReceive('verifyAgainstDummy')->once()->with('pw');

        $unknown = $this->capture(fn () => $this->service->login('nobody@x.test', 'pw'));

        $this->users->shouldReceive('findCredentialsByEmail')->with('pat@x.test')->andReturn(new UserCredentials(self::USER_ID, UserRole::Patient, 'hash'));
        $this->hasher->shouldReceive('verify')->once()->with('pw', 'hash')->andReturnFalse();

        $wrong = $this->capture(fn () => $this->service->login('pat@x.test', 'pw'));

        $this->assertSame(ErrorCode::INVALID_CREDENTIALS, $unknown->errorCode);
        $this->assertSame([$unknown->errorCode, $unknown->status, $unknown->getMessage()], [$wrong->errorCode, $wrong->status, $wrong->getMessage()]);
    }

    public function test_login_issues_a_pair_and_stores_only_the_refresh_hash(): void
    {
        $this->users->shouldReceive('findCredentialsByEmail')->andReturn(new UserCredentials(self::USER_ID, UserRole::Doctor, 'hash'));
        $this->hasher->shouldReceive('verify')->andReturnTrue();
        $stored = null;
        $this->tokens->shouldReceive('insert')->once()->andReturnUsing(function ($id, $userId, string $hashHex) use (&$stored): void {
            $stored = $hashHex;
        });

        $pair = $this->service->login('doc@x.test', 'pw');

        $this->assertSame(hash('sha256', $pair->refreshToken), $stored);
        $this->assertSame(900, $pair->accessTokenExpiresIn);
    }

    public function test_refresh_with_a_dead_token_is_401(): void
    {
        $this->tokens->shouldReceive('revokeLive')->andReturnNull();

        $e = $this->capture(fn () => $this->service->refresh('dead'));

        $this->assertSame(ErrorCode::INVALID_REFRESH_TOKEN, $e->errorCode);
        $this->assertSame(401, $e->status);
    }

    public function test_refresh_rotates(): void
    {
        $this->tokens->shouldReceive('revokeLive')->once()->andReturn(self::USER_ID);
        $this->users->shouldReceive('findById')->with(self::USER_ID)
            ->andReturn(new User(self::USER_ID, 'p@x.test', UserRole::Patient, (new FrozenClock)->now()));
        $this->tokens->shouldReceive('insert')->once();

        $this->assertNotSame('old', $this->service->refresh('old')->refreshToken);
    }

    private function capture(callable $call): AppException
    {
        try {
            $call();
        } catch (AppException $e) {
            return $e;
        }
        $this->fail('Expected an AppException');
    }
}
