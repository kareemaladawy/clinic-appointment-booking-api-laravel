<?php

namespace App\Support\Pagination;

final class Keyset
{
    /**
     * Queries fetch size + 1 rows; the extra row only signals that another page exists.
     *
     * @template T
     *
     * @param  list<T>  $rows
     * @return array{0: list<T>, 1: bool} [page items, hasMore]
     */
    public static function split(array $rows, int $size): array
    {
        $hasMore = count($rows) > $size;

        return [array_slice($rows, 0, $size), $hasMore];
    }

    /** Row-value comparison operator for the next page in the given direction. */
    public static function comparator(bool $descending): string
    {
        return $descending ? '<' : '>';
    }
}
