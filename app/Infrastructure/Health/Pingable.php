<?php

namespace App\Infrastructure\Health;

/** A dependency probed by /health/ready. Register new ones in AppServiceProvider::PINGABLES. */
interface Pingable
{
    public function name(): string;

    /** Throws when the dependency is unreachable. */
    public function ping(): void;
}
