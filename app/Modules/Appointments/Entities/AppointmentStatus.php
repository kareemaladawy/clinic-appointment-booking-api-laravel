<?php

namespace App\Modules\Appointments\Entities;

/** Mirrors the Postgres enum `appointment_status` (FR-030). */
enum AppointmentStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
