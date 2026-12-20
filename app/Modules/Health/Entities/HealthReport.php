<?php

namespace App\Modules\Health\Entities;

final readonly class HealthReport
{
    public const STATUS_UP = 'up';

    public const STATUS_DOWN = 'down';

    /** @param array<string, array{status: string, latencyMs: int}> $checks */
    public function __construct(public array $checks) {}

    public function isHealthy(): bool
    {
        foreach ($this->checks as $check) {
            if ($check['status'] !== self::STATUS_UP) {
                return false;
            }
        }

        return true;
    }
}
