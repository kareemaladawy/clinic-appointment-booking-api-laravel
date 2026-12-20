<?php

namespace App\Modules\Doctors\Resources;

use App\Modules\Doctors\Entities\Doctor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read Doctor $resource */
final class DoctorResource extends JsonResource
{
    /** @return array{id: string, displayName: string, slug: ?string, specialty: array{id: string, name: string}} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'displayName' => $this->resource->displayName,
            'slug' => $this->resource->slug,
            'specialty' => ['id' => $this->resource->specialtyId, 'name' => $this->resource->specialtyName],
        ];
    }
}
