<?php

namespace App\Modules\Specialties\Resources;

use App\Modules\Specialties\Entities\Specialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read Specialty $resource */
final class SpecialtyResource extends JsonResource
{
    /** @return array{id: string, name: string} */
    public function toArray(Request $request): array
    {
        return ['id' => $this->resource->id, 'name' => $this->resource->name];
    }
}
