<?php

namespace App\Infrastructure\Constants;

/** Field length limits shared by request validation and the schema. */
final class InputLimits
{
    public const EMAIL_MAX = 254;

    public const PASSWORD_MIN = 8;

    /** Kept even though argon2 has no 72-byte cap, so the contract survives an algorithm change. */
    public const PASSWORD_MAX = 72;

    public const SPECIALTY_NAME_MAX = 100;

    public const DISPLAY_NAME_MAX = 100;

    public const SLUG_MAX = 120;

    /** Room left in a slug for a collision suffix such as "-12". */
    public const SLUG_BASE_MAX = 110;

    public const REFRESH_TOKEN_MAX = 128;

    public const IDEMPOTENCY_KEY_PATTERN = '/^[A-Za-z0-9_-]{8,128}$/';

    public const REQUEST_ID_PATTERN = '/^[A-Za-z0-9._-]{1,128}$/';
}
