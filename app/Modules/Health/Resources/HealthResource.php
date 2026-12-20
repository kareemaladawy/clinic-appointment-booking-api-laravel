<?php

namespace App\Modules\Health\Resources;

use App\Modules\Health\Entities\HealthReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read HealthReport $resource */
final class HealthResource extends JsonResource
{
    public const STATUS_OK = 'ok';

    public const STATUS_UNAVAILABLE = 'unavailable';

    /** @return array{status: string, checks: array<string, array{status: string, latencyMs: int}>} */
    public function toArray(Request $request): array
    {
        return [
            'status' => $this->resource->isHealthy() ? self::STATUS_OK : self::STATUS_UNAVAILABLE,
            'checks' => $this->resource->checks,
        ];
    }
}
