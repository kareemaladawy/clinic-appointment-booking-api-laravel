<?php

namespace App\Infrastructure\Constants;

/** Mirrors the Postgres enum `user_role`. */
enum UserRole: string
{
    case Patient = 'patient';
    case Doctor = 'doctor';
    case Admin = 'admin';
}
