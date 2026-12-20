<?php

namespace App\Modules\Slots\Resources;

use App\Modules\Slots\Entities\Slot;
use App\Support\Time\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read Slot $resource */
final class SlotResource extends JsonResource
{
    /** @return array{id: string, doctorId: string, startsAt: string, endsAt: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'doctorId' => $this->resource->doctorId,
            'startsAt' => IsoTime::format($this->resource->startsAt),
            'endsAt' => IsoTime::format($this->resource->endsAt),
        ];
    }
}
