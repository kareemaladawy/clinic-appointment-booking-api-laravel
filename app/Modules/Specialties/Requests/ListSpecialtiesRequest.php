<?php

namespace App\Modules\Specialties\Requests;

use App\Infrastructure\Http\Requests\ListRequest;

/** GET /v1/specialties?size&cursor (sorted by name). */
final class ListSpecialtiesRequest extends ListRequest
{
    public function rules(): array
    {
        return $this->paginationRules();
    }
}
