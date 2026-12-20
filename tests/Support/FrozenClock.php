<?php

namespace Tests\Support;

use App\Infrastructure\Clock\Clock;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;

/** A clock that only moves when the test says so. */
final class FrozenClock implements Clock
{
    private CarbonImmutable $now;

    public function __construct(?CarbonImmutable $now = null)
    {
        $this->now = ($now ?? CarbonImmutable::now(IsoTime::UTC))->utc()->startOfSecond();
    }

    public function now(): CarbonImmutable
    {
        return $this->now;
    }

    public function advanceSeconds(int $seconds): void
    {
        $this->now = $this->now->addSeconds($seconds);
    }

    public function set(CarbonImmutable $now): void
    {
        $this->now = $now->utc();
    }
}
