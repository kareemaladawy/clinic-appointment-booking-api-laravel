<?php

namespace App\Modules\Appointments\Entities;

use Carbon\CarbonImmutable;

/** An appointment row held FOR UPDATE, with its slot's times. */
final readonly class LockedAppointment
{
    public function __construct(
        public string $id,
        public string $patientId,
        public string $slotId,
        public AppointmentStatus $status,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}
}
