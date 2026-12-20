<?php

namespace App\Modules\Doctors\Requests;

use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Http\Requests\ApiRequest;

/** PATCH body: { displayName?, specialtyId? }, at least one. */
final class UpdateDoctorRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'displayName' => ['required_without:specialtyId', 'string', 'min:1', 'max:'.InputLimits::DISPLAY_NAME_MAX],
            'specialtyId' => ['required_without:displayName', 'uuid'],
        ];
    }

    public function displayName(): ?string
    {
        return $this->optionalString('displayName');
    }

    public function specialtyId(): ?string
    {
        return $this->optionalString('specialtyId');
    }
}
