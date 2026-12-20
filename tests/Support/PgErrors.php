<?php

namespace Tests\Support;

use App\Infrastructure\Database\PgError;
use Illuminate\Database\QueryException;
use PDOException;

/** Builds QueryExceptions shaped like the ones pdo_pgsql raises. */
final class PgErrors
{
    public static function unique(string $constraint): QueryException
    {
        return self::make(PgError::UNIQUE_VIOLATION, 'duplicate key value violates unique constraint "'.$constraint.'"');
    }

    public static function exclusion(string $constraint): QueryException
    {
        return self::make(PgError::EXCLUSION_VIOLATION, 'conflicting key value violates exclusion constraint "'.$constraint.'"');
    }

    public static function foreignKey(string $constraint): QueryException
    {
        return self::make(PgError::FOREIGN_KEY_VIOLATION, 'insert or update violates foreign key constraint "'.$constraint.'"');
    }

    private static function make(string $sqlState, string $message): QueryException
    {
        $pdo = new PDOException('SQLSTATE['.$sqlState.']: ERROR:  '.$message);
        $pdo->errorInfo = [$sqlState, 7, 'ERROR:  '.$message];

        return new QueryException('pgsql', 'insert into t values (?)', ['x'], $pdo);
    }
}
