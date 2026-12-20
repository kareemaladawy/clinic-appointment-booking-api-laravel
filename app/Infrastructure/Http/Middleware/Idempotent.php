<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Cache\CacheKeyBuilder;
use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Constants\InputLimits;
use App\Infrastructure\Constants\RedisKeyPrefix;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Idempotency\IdempotencyStore;
use App\Support\Crypto\Digest;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Honors an optional Idempotency-Key on retryable mutations (FR-027, research B8).
 *
 * - The key is scoped to the caller and the route, so nobody can replay another user's response.
 * - Same key + same request => the stored response is replayed with Idempotency-Replayed: true.
 * - Same key + different request => 422 IDEMPOTENCY_KEY_MISMATCH.
 * - Same key while the first request is still running => 409 IDEMPOTENCY_REQUEST_IN_PROGRESS.
 * - 2xx and 4xx results are stored (a retried "slot already booked" stays stable); on 5xx the key
 *   is released so the client can retry.
 */
final class Idempotent
{
    private const REPLAYED = 'true';

    public function __construct(private readonly IdempotencyStore $store) {}

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(HttpHeader::IDEMPOTENCY_KEY);
        if ($key === null) {
            return $next($request);
        }
        if (preg_match(InputLimits::IDEMPOTENCY_KEY_PATTERN, $key) !== 1) {
            throw AppException::forField(ErrorCode::VALIDATION_FAILED, Response::HTTP_BAD_REQUEST, HttpHeader::IDEMPOTENCY_KEY);
        }

        $route = $request->route();
        $principal = Principal::fromRequest($request);
        $storeKey = CacheKeyBuilder::key(RedisKeyPrefix::IDEMPOTENCY, $principal->userId, (string) $route?->getName(), $key);
        $fingerprint = Digest::canonicalJsonSha256Hex([
            'method' => $request->getMethod(),
            'route' => $route?->uri(),
            'params' => $route?->parameters() ?? [],
            'body' => $request->json()->all(),
        ]);

        $existing = $this->store->reserve($storeKey, $fingerprint);
        if ($existing !== null) {
            if ($existing->fingerprint !== $fingerprint) {
                throw AppException::forField(ErrorCode::IDEMPOTENCY_KEY_MISMATCH, Response::HTTP_UNPROCESSABLE_ENTITY, HttpHeader::IDEMPOTENCY_KEY);
            }
            if ($existing->isPending() || $existing->status === null) {
                throw AppException::forField(ErrorCode::IDEMPOTENCY_REQUEST_IN_PROGRESS, Response::HTTP_CONFLICT, HttpHeader::IDEMPOTENCY_KEY);
            }

            return JsonResponse::fromJsonString((string) $existing->body, $existing->status, [
                HttpHeader::IDEMPOTENCY_REPLAYED => self::REPLAYED,
            ]);
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $this->store->release($storeKey);
            throw $e;
        }

        if ($response->getStatusCode() >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $this->store->release($storeKey);
        } else {
            $this->store->complete($storeKey, $fingerprint, $response->getStatusCode(), (string) $response->getContent());
        }

        return $response;
    }
}
