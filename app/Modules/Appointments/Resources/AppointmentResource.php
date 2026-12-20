<?php

namespace App\Modules\Appointments\Resources;

use App\Modules\Appointments\Entities\AppointmentView;
use App\Support\Time\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * AppointmentResponse. `patient` is included for doctor and admin viewers only (FR-028).
 *
 * @property-read AppointmentView $resource
 */
final class AppointmentResource extends JsonResource
{
    public function __construct(AppointmentView $appointment, private readonly bool $includePatient)
    {
        parent::__construct($appointment);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a = $this->resource;
        $body = [
            'id' => $a->id,
            'status' => $a->status->value,
            'createdAt' => IsoTime::format($a->createdAt),
            'cancelledAt' => IsoTime::formatNullable($a->cancelledAt),
            'slot' => ['id' => $a->slotId, 'startsAt' => IsoTime::format($a->startsAt), 'endsAt' => IsoTime::format($a->endsAt)],
            'doctor' => [
                'id' => $a->doctorId,
                'displayName' => $a->doctorDisplayName,
                'specialty' => ['id' => $a->specialtyId, 'name' => $a->specialtyName],
            ],
        ];
        if ($this->includePatient) {
            $body['patient'] = ['id' => $a->patientId, 'email' => $a->patientEmail];
        }

        return $body;
    }
}
