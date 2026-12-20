<?php

namespace App\Modules\Specialties\Requests;

use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Http\Requests\ApiRequest;

final class CreateSpecialtyRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:'.InputLimits::SPECIALTY_NAME_MAX],
        ];
    }

    public function name(): string
    {
        return $this->requiredString('name');
    }
}
