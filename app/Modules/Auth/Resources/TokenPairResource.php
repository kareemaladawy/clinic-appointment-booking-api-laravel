<?php

namespace App\Modules\Auth\Resources;

use App\Modules\Auth\Entities\TokenPair;
use App\Support\Time\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * TokenPairResponse.
 *
 * @property-read TokenPair $resource
 */
final class TokenPairResource extends JsonResource
{
    public const TOKEN_TYPE = 'Bearer';

    /** @return array{accessToken: string, accessTokenExpiresIn: int, refreshToken: string, refreshTokenExpiresAt: string, tokenType: string} */
    public function toArray(Request $request): array
    {
        return [
            'accessToken' => $this->resource->accessToken,
            'accessTokenExpiresIn' => $this->resource->accessTokenExpiresIn,
            'refreshToken' => $this->resource->refreshToken,
            'refreshTokenExpiresAt' => IsoTime::format($this->resource->refreshTokenExpiresAt),
            'tokenType' => self::TOKEN_TYPE,
        ];
    }
}
