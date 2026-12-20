<?php

namespace App\Infrastructure\Auth;

use App\Infrastructure\Cache\CacheKeyBuilder;
use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\RedisKeyPrefix;
use App\Support\Crypto\Base64Url;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * argon2id with memory, time cost and parallelism from config (research B5).
 *
 * Login for an unknown email verifies against a dummy hash made with the SAME parameters, so
 * both paths cost one argon2 verify and timing does not reveal which emails exist (FR-007).
 * PHP has no long-lived boot, so the dummy hash is cached in Redis per parameter set.
 */
class PasswordHasher
{
    private const DUMMY_SECRET_BYTES = 32;

    private ?string $dummyHash = null;

    public function __construct(
        private readonly AppConfig $config,
        private readonly Cache $cache,
    ) {}

    public function hash(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, $this->options());
    }

    public function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /** Burns the same CPU and memory as a real verify; the result is always "no match". */
    public function verifyAgainstDummy(string $password): void
    {
        password_verify($password, $this->dummyHash());
    }

    private function dummyHash(): string
    {
        if ($this->dummyHash !== null) {
            return $this->dummyHash;
        }
        $options = $this->options();
        $key = CacheKeyBuilder::key(RedisKeyPrefix::AUTH, 'dummy-hash', implode('-', $options));
        $hash = $this->cache->rememberForever(
            $key,
            fn (): string => $this->hash(Base64Url::encode(random_bytes(self::DUMMY_SECRET_BYTES))),
        );

        return $this->dummyHash = (string) $hash;
    }

    /** @return array{memory_cost: int, time_cost: int, threads: int} */
    private function options(): array
    {
        return [
            'memory_cost' => $this->config->passwordHashMemoryKib(),
            'time_cost' => $this->config->passwordHashTimeCost(),
            'threads' => $this->config->passwordHashParallelism(),
        ];
    }
}
