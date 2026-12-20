<?php

namespace App\Infrastructure\Auth;

use App\Infrastructure\Constants\UserRole;

final class RoleCheck
{
    /**
     * Deny by default: an empty allowlist allows nobody.
     *
     * @param  list<UserRole>  $allowed
     */
    public static function allows(UserRole $role, array $allowed): bool
    {
        return in_array($role, $allowed, true);
    }
}
