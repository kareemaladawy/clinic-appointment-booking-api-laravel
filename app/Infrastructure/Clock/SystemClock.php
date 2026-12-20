<?php

namespace App\Infrastructure\Clock;

use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;

final class SystemClock implements Clock
{
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(IsoTime::UTC);
    }
}
