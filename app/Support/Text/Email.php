<?php

namespace App\Support\Text;

final class Email
{
    /** Emails are unique case-insensitively (FR-001), so they are stored trimmed and lower-cased. */
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }
}
