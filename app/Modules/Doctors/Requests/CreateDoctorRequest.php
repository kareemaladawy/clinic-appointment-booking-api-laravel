<?php

namespace App\Modules\Doctors\Requests;

use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Http\Requests\ApiRequest;

final class CreateDoctorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:'.InputLimits::EMAIL_MAX],
            'password' => ['required', 'string', 'min:'.InputLimits::PASSWORD_MIN, 'max:'.InputLimits::PASSWORD_MAX],
            'displayName' => ['required', 'string', 'min:1', 'max:'.InputLimits::DISPLAY_NAME_MAX],
            'specialtyId' => ['required', 'uuid'],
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

    public function displayName(): string
    {
        return $this->requiredString('displayName');
    }

    public function specialtyId(): string
    {
        return $this->requiredString('specialtyId');
    }
}
