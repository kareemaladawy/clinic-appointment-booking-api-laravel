<?php

namespace App\Modules\Slots\Resources;

use App\Modules\Slots\Entities\OwnSlot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read OwnSlot $resource */
final class OwnSlotResource extends JsonResource
{
    /** @return array{id: string, doctorId: string, startsAt: string, endsAt: string, isBooked: bool, appointmentId: ?string} */
    public function toArray(Request $request): array
    {
        return (new SlotResource($this->resource->slot))->toArray($request) + [
            'isBooked' => $this->resource->isBooked(),
            'appointmentId' => $this->resource->activeAppointmentId,
        ];
    }
}
