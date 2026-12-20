<?php

namespace App\Support\Pagination;

/** The last row of a page: its sort value and its unique id tie-breaker. */
final readonly class KeysetPosition
{
    public function __construct(
        public string $sortValue,
        public string $id,
    ) {}
}
