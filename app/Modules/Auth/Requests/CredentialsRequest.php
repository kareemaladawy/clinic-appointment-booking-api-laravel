<?php

namespace App\Modules\Auth\Requests;

use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Http\Requests\ApiRequest;

/** Body of POST /v1/auth/register and /v1/auth/login: { email, password }. */
class CredentialsRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:'.InputLimits::EMAIL_MAX],
            'password' => ['required', 'string', 'min:'.InputLimits::PASSWORD_MIN, 'max:'.InputLimits::PASSWORD_MAX],
        ];
    }

    public function email(): string
    {
        return $this->requiredString('email');
    }

    public function password(): string
    {
        return $this->requiredString('password');
    }
}
