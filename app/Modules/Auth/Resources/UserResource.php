<?php

namespace App\Modules\Auth\Resources;

use App\Modules\Users\Entities\User;
use App\Support\Time\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * UserResponse: never includes the password or its hash.
 *
 * @property-read User $resource
 */
final class UserResource extends JsonResource
{
    /** @return array{id: string, email: string, role: string, createdAt: string} */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'email' => $this->resource->email,
            'role' => $this->resource->role->value,
            'createdAt' => IsoTime::format($this->resource->createdAt),
        ];
    }
}
