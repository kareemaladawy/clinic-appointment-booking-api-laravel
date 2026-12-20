<?php

namespace App\Infrastructure\Health;

use Illuminate\Contracts\Redis\Factory as RedisFactory;

final class RedisPing implements Pingable
{
    public function __construct(
        private readonly RedisFactory $redis,
        private readonly string $name,
        private readonly string $connection,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function ping(): void
    {
        $this->redis->connection($this->connection)->ping();
    }
}
