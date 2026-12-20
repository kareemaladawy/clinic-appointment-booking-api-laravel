<?php

namespace App\Support\Text;

use App\Infrastructure\Constants\InputLimits;
use Illuminate\Support\Str;

final class Slug
{
    public const FALLBACK = 'doctor';

    private const SEPARATOR = '-';

    /** Lower-case ASCII words joined by hyphens; matches chk_doctors_slug_format. */
    public static function from(string $text): string
    {
        $slug = Str::slug($text, self::SEPARATOR);
        $slug = trim(substr($slug, 0, InputLimits::SLUG_BASE_MAX), self::SEPARATOR);

        return $slug === '' ? self::FALLBACK : $slug;
    }

    /** "anna-lee" + 1 => "anna-lee", + 3 => "anna-lee-3". */
    public static function withSuffix(string $base, int $n): string
    {
        return $n <= 1 ? $base : $base.self::SEPARATOR.$n;
    }

    /**
     * Picks the first free slug for $base given the slugs already taken that start with it.
     *
     * @param  list<string>  $taken
     */
    public static function firstAvailable(string $base, array $taken): string
    {
        $takenSet = array_flip($taken);
        for ($n = 1; ; $n++) {
            $candidate = self::withSuffix($base, $n);
            if (! isset($takenSet[$candidate])) {
                return $candidate;
            }
        }
    }
}
