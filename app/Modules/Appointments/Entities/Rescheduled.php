<?php

namespace App\Modules\Appointments\Entities;

final readonly class Rescheduled
{
    public function __construct(
        public AppointmentView $cancelled,
        public AppointmentView $booked,
    ) {}
}
