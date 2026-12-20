<?php

namespace App\Infrastructure\Auth\Ownership;

use App\Infrastructure\Errors\ErrorCode;

/** Resources with an owner, checked by the single reusable EnsureOwnership middleware. */
enum OwnedResource: string
{
    case Appointment = 'appointment';
    case Slot = 'slot';

    /** Non-owners get the same 404 code as a missing id, so ids cannot be probed (FR-012). */
    public function notFoundCode(): ErrorCode
    {
        return match ($this) {
            self::Appointment => ErrorCode::APPOINTMENT_NOT_FOUND,
            self::Slot => ErrorCode::SLOT_NOT_FOUND,
        };
    }
}
