<?php

namespace App\Modules\Appointments\Entities;

use Carbon\CarbonImmutable;

/** An appointment joined with its slot, doctor, specialty and patient, read in one query. */
final readonly class AppointmentView
{
    public function __construct(
        public string $id,
        public AppointmentStatus $status,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $cancelledAt,
        public string $slotId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $doctorId,
        public string $doctorDisplayName,
        public string $specialtyId,
        public string $specialtyName,
        public string $patientId,
        public string $patientEmail,
    ) {}
}
