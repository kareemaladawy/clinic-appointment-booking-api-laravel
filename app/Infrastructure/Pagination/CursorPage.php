<?php

namespace App\Infrastructure\Pagination;

/**
 * One page of a keyset-paginated list.
 *
 * @template T
 */
final readonly class CursorPage
{
    /**
     * @param  list<T>  $items
     */
    public function __construct(
        public array $items,
        public int $size,
        public bool $hasMore,
        public ?string $nextCursor,
    ) {}
}
