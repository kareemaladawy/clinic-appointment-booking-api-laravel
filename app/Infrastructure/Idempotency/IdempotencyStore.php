<?php

namespace App\Infrastructure\Idempotency;

use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\Infrastructure;
use App\Support\Time\Duration;
use Illuminate\Contracts\Redis\Factory as RedisFactory;
use Illuminate\Redis\Connections\Connection;

/** Redis-backed idempotency records (research B8). */
class IdempotencyStore
{
    public function __construct(
        private readonly RedisFactory $redis,
        private readonly AppConfig $config,
    ) {}

    /** How long a `pending` reservation lives if the request dies before completing. */
    public static function pendingTtlSeconds(): int
    {
        return Duration::seconds(30);
    }

    /**
     * Atomically reserves the key (SET NX). Returns null when this request now owns it,
     * otherwise the record already stored under it.
     */
    public function reserve(string $key, string $fingerprint): ?IdempotencyRecord
    {
        $pending = new IdempotencyRecord(IdempotencyRecord::STATE_PENDING, $fingerprint);
        // phpredis: SET key value NX PX <ms>, atomically.
        $reserved = $this->connection()->command('set', [
            $key,
            $pending->toJson(),
            ['nx', 'px' => Duration::toMilliseconds(self::pendingTtlSeconds())],
        ]);
        if ($reserved) {
            return null;
        }
        $existing = $this->connection()->command('get', [$key]);

        // The reservation expired between SET and GET: treat it as still in progress.
        return is_string($existing) ? IdempotencyRecord::fromJson($existing) ?? $pending : $pending;
    }

    public function complete(string $key, string $fingerprint, int $status, string $body): void
    {
        $record = new IdempotencyRecord(IdempotencyRecord::STATE_DONE, $fingerprint, $status, $body);
        $this->connection()->command('set', [$key, $record->toJson(), ['ex' => $this->config->idempotencyTtlSeconds()]]);
    }

    public function release(string $key): void
    {
        $this->connection()->command('del', [$key]);
    }

    private function connection(): Connection
    {
        return $this->redis->connection(Infrastructure::REDIS_CACHE_CONNECTION);
    }
}
