<?php

namespace App\Infrastructure\Database;

use Illuminate\Database\QueryException;
use Throwable;

/**
 * Recognizes Postgres constraint violations by SQLSTATE and constraint NAME (never by message
 * wording). PDO does not expose the constraint field separately, so the quoted identifier is
 * looked up in the driver message; quoted identifiers survive lc_messages localization.
 */
final class PgError
{
    public const UNIQUE_VIOLATION = '23505';

    public const FOREIGN_KEY_VIOLATION = '23503';

    public const EXCLUSION_VIOLATION = '23P01';

    public static function isUniqueViolation(Throwable $e, string $constraint): bool
    {
        return self::matches($e, self::UNIQUE_VIOLATION, $constraint);
    }

    public static function isForeignKeyViolation(Throwable $e, string $constraint): bool
    {
        return self::matches($e, self::FOREIGN_KEY_VIOLATION, $constraint);
    }

    public static function isExclusionViolation(Throwable $e, string $constraint): bool
    {
        return self::matches($e, self::EXCLUSION_VIOLATION, $constraint);
    }

    private static function matches(Throwable $e, string $sqlState, string $constraint): bool
    {
        if (! $e instanceof QueryException) {
            return false;
        }
        $state = $e->errorInfo[0] ?? (string) $e->getCode();
        // The driver message excludes the SQL and bindings that QueryException appends.
        $driverMessage = $e->getPrevious()?->getMessage() ?? $e->getMessage();

        return $state === $sqlState && str_contains($driverMessage, '"'.$constraint.'"');
    }
}
