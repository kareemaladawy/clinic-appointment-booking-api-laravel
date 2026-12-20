<?php

namespace App\Modules\Auth\Requests;

use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Http\Requests\ApiRequest;

/** Body of POST /v1/auth/refresh and /v1/auth/logout: { refreshToken }. */
final class RefreshTokenRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'refreshToken' => ['required', 'string', 'max:'.InputLimits::REFRESH_TOKEN_MAX],
        ];
    }

    public function refreshToken(): string
    {
        return $this->requiredString('refreshToken');
    }
}
