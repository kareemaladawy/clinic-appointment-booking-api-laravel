<?php

namespace App\Infrastructure\Pagination;

use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\PaginationLimits;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Errors\ErrorDetail;
use App\Support\Crypto\Digest;
use App\Support\Pagination\Keyset;
use App\Support\Pagination\KeysetPosition;
use App\Support\Pagination\PageSize;
use App\Support\Pagination\SignedCursor;
use Symfony\Component\HttpFoundation\Response;

/** DI wrapper around the pure cursor helpers; holds the signing secret. */
final class CursorCodec
{
    public function __construct(private readonly AppConfig $config) {}

    /**
     * @param  array<string, mixed>  $filters  every filter and the sort that shape the list
     */
    public function pageRequest(?int $size, ?string $cursor, array $filters): PageRequest
    {
        $filterHash = Digest::canonicalJsonSha256Hex($filters);
        $after = null;
        if ($cursor !== null) {
            $after = SignedCursor::decode($cursor, $filterHash, $this->config->cursorSigningSecret());
            if ($after === null) {
                throw new AppException(
                    ErrorCode::INVALID_CURSOR,
                    Response::HTTP_BAD_REQUEST,
                    [new ErrorDetail(PaginationLimits::CURSOR_PARAM, ErrorCode::INVALID_CURSOR->message())],
                );
            }
        }

        return new PageRequest(
            PageSize::resolve($size, PaginationLimits::DEFAULT_SIZE, PaginationLimits::MAX_SIZE),
            $after,
            $filterHash,
        );
    }

    /**
     * @template T
     *
     * @param  list<T>  $rows  up to size + 1 rows, in list order
     * @param  callable(T): KeysetPosition  $positionOf
     * @return CursorPage<T>
     */
    public function page(array $rows, PageRequest $request, callable $positionOf): CursorPage
    {
        [$items, $hasMore] = Keyset::split($rows, $request->size);
        $next = null;
        if ($hasMore && $items !== []) {
            $next = SignedCursor::encode(
                $positionOf($items[array_key_last($items)]),
                $request->filterHash,
                $this->config->cursorSigningSecret(),
            );
        }

        return new CursorPage($items, $request->size, $hasMore, $next);
    }
}
