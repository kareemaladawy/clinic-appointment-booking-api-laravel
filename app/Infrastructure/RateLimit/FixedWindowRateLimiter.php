<?php

namespace App\Infrastructure\RateLimit;

use App\Infrastructure\Constants\Infrastructure;
use Illuminate\Contracts\Redis\Factory as RedisFactory;

/**
 * Fixed-window counter in Redis, shared by every app instance. INCR and the first PEXPIRE run
 * in one Lua script, so a crash between them can never leave a counter without an expiry.
 */
class FixedWindowRateLimiter
{
    private const SCRIPT = <<<'LUA'
        local count = redis.call('INCR', KEYS[1])
        if count == 1 then
          redis.call('PEXPIRE', KEYS[1], ARGV[1])
        end
        return {count, redis.call('PTTL', KEYS[1])}
        LUA;

    public function __construct(private readonly RedisFactory $redis) {}

    public function hit(string $key, int $windowMilliseconds): RateLimitHit
    {
        /** @var array{0: int, 1: int} $result */
        $result = $this->redis->connection(Infrastructure::REDIS_CACHE_CONNECTION)
            // phpredis signature: eval(script, [keys..., args...], numberOfKeys).
            ->command('eval', [self::SCRIPT, [$key, $windowMilliseconds], 1]);

        return new RateLimitHit((int) $result[0], max(0, (int) $result[1]));
    }
}
