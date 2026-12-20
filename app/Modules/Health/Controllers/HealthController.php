<?php

namespace App\Modules\Health\Controllers;

use App\Modules\Health\Entities\HealthReport;
use App\Modules\Health\Resources\HealthResource;
use App\Modules\Health\Services\HealthService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class HealthController
{
    public function __construct(private readonly HealthService $health) {}

    /** Liveness: the process is up. Touches no dependency. */
    public function live(): JsonResponse
    {
        return (new HealthResource(new HealthReport([])))->response();
    }

    /** Readiness: Postgres, Redis and the queue Redis each answer ping(). 503 if any is down. */
    public function ready(): JsonResponse
    {
        $report = $this->health->readiness();

        return (new HealthResource($report))
            ->response()
            ->setStatusCode($report->isHealthy() ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
    }
}
