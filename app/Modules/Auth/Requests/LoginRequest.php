<?php

namespace App\Modules\Auth\Requests;

use App\Infrastructure\Constants\InputLimits;

final class LoginRequest extends CredentialsRequest
{
    /** No minimum length on login: a short password is just a wrong password (401), not a 400. */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:'.InputLimits::EMAIL_MAX],
            'password' => ['required', 'string', 'max:'.InputLimits::PASSWORD_MAX],
        ];
    }
}
