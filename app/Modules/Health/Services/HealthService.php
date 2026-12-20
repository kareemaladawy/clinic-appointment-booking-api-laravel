<?php

namespace App\Modules\Health\Services;

use App\Infrastructure\Health\Pingable;
use App\Infrastructure\Logging\AppLogger;
use App\Modules\Health\Entities\HealthReport;
use App\Support\Time\Duration;
use Throwable;

class HealthService
{
    /** @param iterable<Pingable> $pingables */
    public function __construct(private readonly iterable $pingables) {}

    /** Pings every dependency through its client's ping() and reports each one. */
    public function readiness(): HealthReport
    {
        $checks = [];
        foreach ($this->pingables as $pingable) {
            $startedAt = microtime(true);
            try {
                $pingable->ping();
                $status = HealthReport::STATUS_UP;
            } catch (Throwable $e) {
                $status = HealthReport::STATUS_DOWN;
                AppLogger::for(self::class)->warning('Dependency check failed', ['dependency' => $pingable->name(), 'err' => $e]);
            }
            $checks[$pingable->name()] = [
                'status' => $status,
                'latencyMs' => Duration::elapsedMilliseconds($startedAt, microtime(true)),
            ];
        }

        return new HealthReport($checks);
    }
}
