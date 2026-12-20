<?php

namespace App\Infrastructure\Http\Resources;

use App\Infrastructure\Pagination\CursorPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * List envelope: { data: [...], page: { size, hasMore, nextCursor } } (FR-031).
 * No total count: COUNT(*) would cost what keyset paging saves.
 *
 * @property-read CursorPage $resource
 *
 * @phpstan-property-read CursorPage<mixed> $resource
 */
final class CursorPageResource extends JsonResource
{
    /**
     * @param  CursorPage<mixed>  $page
     * @param  Closure(mixed): JsonResource  $toItem
     */
    public function __construct(CursorPage $page, private readonly Closure $toItem)
    {
        parent::__construct($page);
    }

    /** @return array{data: list<mixed>, page: array{size: int, hasMore: bool, nextCursor: ?string}} */
    public function toArray(Request $request): array
    {
        return [
            'data' => array_map(fn (mixed $item): mixed => ($this->toItem)($item)->toArray($request), $this->resource->items),
            'page' => [
                'size' => $this->resource->size,
                'hasMore' => $this->resource->hasMore,
                'nextCursor' => $this->resource->nextCursor,
            ],
        ];
    }
}
