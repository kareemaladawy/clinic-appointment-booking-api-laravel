<?php

namespace App\Modules\Appointments\Requests;

use App\Infrastructure\Http\Requests\ApiRequest;

/** Body of POST /v1/appointments and POST /v1/appointments/{id}/reschedule: { slotId }. */
class SlotSelectionRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['slotId' => ['required', 'uuid']];
    }

    public function slotId(): string
    {
        return $this->requiredString('slotId');
    }
}
