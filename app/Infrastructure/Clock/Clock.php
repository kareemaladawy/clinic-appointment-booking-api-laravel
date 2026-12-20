<?php

namespace App\Infrastructure\Clock;

use Carbon\CarbonImmutable;

/**
 * "Now" for business rules. Services and SQL `:now` parameters both use it, so the app and the
 * database agree on what "future" means, and tests can freeze time.
 */
interface Clock
{
    public function now(): CarbonImmutable;
}
