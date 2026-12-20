<?php

namespace App\Modules\Doctors\Requests;

use App\Infrastructure\Http\Requests\ListRequest;

/** GET /v1/doctors?specialtyId&size&cursor (sorted by displayName). */
final class ListDoctorsRequest extends ListRequest
{
    public function rules(): array
    {
        return ['specialtyId' => ['sometimes', 'uuid']] + $this->paginationRules();
    }

    public function specialtyId(): ?string
    {
        return $this->optionalString('specialtyId');
    }
}
