<?php

namespace App\Infrastructure\RateLimit;

final readonly class RateLimitHit
{
    public function __construct(
        public int $count,
        public int $resetsInMilliseconds,
    ) {}
}
