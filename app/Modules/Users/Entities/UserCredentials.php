<?php

namespace App\Modules\Users\Entities;

use App\Infrastructure\Constants\UserRole;

/** Login-only projection. Never leaves the auth flow. */
final readonly class UserCredentials
{
    public function __construct(
        public string $id,
        public UserRole $role,
        public string $passwordHash,
    ) {}
}
