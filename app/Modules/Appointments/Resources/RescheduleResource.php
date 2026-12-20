<?php

namespace App\Modules\Appointments\Resources;

use App\Modules\Appointments\Entities\Rescheduled;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * RescheduleResponse: { cancelled, booked }. Only patients reschedule, so no patient object.
 *
 * @property-read Rescheduled $resource
 */
final class RescheduleResource extends JsonResource
{
    /** @return array{cancelled: array<string, mixed>, booked: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        return [
            'cancelled' => (new AppointmentResource($this->resource->cancelled, false))->toArray($request),
            'booked' => (new AppointmentResource($this->resource->booked, false))->toArray($request),
        ];
    }
}
