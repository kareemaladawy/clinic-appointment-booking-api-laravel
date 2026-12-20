<?php

namespace App\Support\Filtering;

final class QueryAllowlist
{
    /**
     * Names of query parameters that the endpoint does not accept (FR-032).
     *
     * @param  array<string, mixed>  $query
     * @param  list<string>  $allowed
     * @return list<string>
     */
    public static function unknownKeys(array $query, array $allowed): array
    {
        return array_values(array_diff(array_map('strval', array_keys($query)), $allowed));
    }
}
