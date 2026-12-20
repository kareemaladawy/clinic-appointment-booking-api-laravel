<?php

namespace App\Support\Time;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * ISO-8601 parsing and formatting. Input must carry an offset or `Z` (local times are
 * ambiguous); output is always UTC with millisecond precision and a `Z` suffix.
 */
final class IsoTime
{
    public const UTC = 'UTC';

    /** Date, time, optional fraction, and a mandatory `Z` or ±hh:mm offset. */
    public const WITH_OFFSET_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/';

    private const OUTPUT_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    public static function hasOffset(string $value): bool
    {
        return preg_match(self::WITH_OFFSET_PATTERN, $value) === 1;
    }

    public static function parse(string $value): CarbonImmutable
    {
        if (! self::hasOffset($value)) {
            throw new InvalidArgumentException('Timestamp must be ISO-8601 with an offset or Z');
        }

        return CarbonImmutable::parse($value)->utc();
    }

    /** Parses a timestamp coming back from Postgres (session time zone is UTC). */
    public static function fromDatabase(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::UTC)->utc();
    }

    public static function format(DateTimeInterface $value): string
    {
        return CarbonImmutable::instance($value)->utc()->format(self::OUTPUT_FORMAT);
    }

    public static function formatNullable(?DateTimeInterface $value): ?string
    {
        return $value === null ? null : self::format($value);
    }
}
