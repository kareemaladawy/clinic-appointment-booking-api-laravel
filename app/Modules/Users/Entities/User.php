<?php

namespace App\Modules\Users\Entities;

use App\Infrastructure\Constants\UserRole;
use Carbon\CarbonImmutable;

/** A user without credentials; safe to return to clients. */
final readonly class User
{
    public function __construct(
        public string $id,
        public string $email,
        public UserRole $role,
        public CarbonImmutable $createdAt,
    ) {}
}
