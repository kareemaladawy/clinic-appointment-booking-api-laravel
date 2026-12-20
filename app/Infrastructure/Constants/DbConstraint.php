<?php

namespace App\Infrastructure\Constants;

/** Constraint names that the app maps to error codes (contracts/error-codes.md). */
final class DbConstraint
{
    public const USERS_EMAIL_UNIQUE = 'uq_users_email';

    public const SPECIALTIES_NAME_UNIQUE = 'uq_specialties_name_lower';

    public const DOCTORS_SPECIALTY_FK = 'fk_doctors_specialty_id';

    public const DOCTORS_SLUG_UNIQUE = 'uq_doctors_slug';

    public const SLOTS_NO_OVERLAP = 'ex_slots_doctor_id_period';

    public const APPOINTMENTS_ONE_ACTIVE_PER_SLOT = 'uq_appointments_slot_id_active';
}
