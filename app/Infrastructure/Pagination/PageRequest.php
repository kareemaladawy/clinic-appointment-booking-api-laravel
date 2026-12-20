<?php

namespace App\Infrastructure\Pagination;

use App\Support\Pagination\KeysetPosition;

/** A validated list request: clamped size, decoded cursor position, and the filter hash it is bound to. */
final readonly class PageRequest
{
    public function __construct(
        public int $size,
        public ?KeysetPosition $after,
        public string $filterHash,
    ) {}

    /** Rows to fetch: one extra row tells whether another page exists. */
    public function fetchLimit(): int
    {
        return $this->size + 1;
    }
}
