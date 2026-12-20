<?php

namespace Tests\Feature;

use App\Infrastructure\Clock\Clock;
use App\Infrastructure\Constants\Infrastructure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\Support\Actors;
use Tests\Support\FrozenClock;
use Tests\TestCase;

/**
 * Integration tests: the real HTTP kernel against real Postgres (migrated once, each test in a
 * rolled-back transaction) and real Redis (flushed before each test). Time is frozen through the
 * injected Clock so "past", "started" and "expired" can be tested deterministically.
 */
abstract class FeatureTestCase extends TestCase
{
    use Actors;
    use RefreshDatabase;

    /** migrate:fresh must also drop the Postgres enum types. */
    protected bool $dropTypes = true;

    protected FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::connection(Infrastructure::REDIS_CACHE_CONNECTION)->flushdb();
        Redis::connection(Infrastructure::REDIS_QUEUE_CONNECTION)->flushdb();
        $this->clock = new FrozenClock;
        $this->app->instance(Clock::class, $this->clock);
    }
}
