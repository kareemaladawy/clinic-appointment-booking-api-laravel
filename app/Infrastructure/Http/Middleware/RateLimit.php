<?php

namespace App\Infrastructure\Http\Middleware;

use App\Infrastructure\Cache\CacheKeyBuilder;
use App\Infrastructure\Config\AppConfig;
use App\Infrastructure\Constants\HttpHeader;
use App\Infrastructure\Constants\RedisKeyPrefix;
use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use App\Infrastructure\Http\MiddlewareAlias;
use App\Infrastructure\RateLimit\FixedWindowRateLimiter;
use App\Infrastructure\RateLimit\RateLimitPolicy;
use App\Support\Crypto\Digest;
use App\Support\Text\Email;
use App\Support\Time\Duration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Redis-backed limits on auth endpoints, shared across instances (FR-008, research B9).
 * Every policy counts per client IP; LOGIN also counts per email (hashed, so the key holds no
 * PII), which slows credential stuffing from rotating IPs. Either counter trips the limit.
 */
final class RateLimit
{
    private const EMAIL_FIELD = 'email';

    private const DIMENSION_IP = 'ip';

    private const DIMENSION_EMAIL = 'email';

    public function __construct(
        private readonly FixedWindowRateLimiter $limiter,
        private readonly AppConfig $config,
    ) {}

    public static function policy(RateLimitPolicy $policy): string
    {
        return MiddlewareAlias::with(MiddlewareAlias::RATE_LIMIT, [$policy->value]);
    }

    public function handle(Request $request, Closure $next, string $policy): Response
    {
        $limitPolicy = RateLimitPolicy::from($policy);
        $windowMs = Duration::toMilliseconds($this->config->rateLimitAuthWindowSeconds());
        $max = $this->config->rateLimitAuthMaxAttempts();

        $keys = [CacheKeyBuilder::key(RedisKeyPrefix::RATE_LIMIT, $limitPolicy->value, self::DIMENSION_IP, (string) $request->ip())];
        $email = $request->input(self::EMAIL_FIELD);
        if ($limitPolicy->keysByEmail() && is_string($email) && $email !== '') {
            $keys[] = CacheKeyBuilder::key(
                RedisKeyPrefix::RATE_LIMIT,
                $limitPolicy->value,
                self::DIMENSION_EMAIL,
                Digest::sha256Hex(Email::normalize($email)),
            );
        }

        $retryAfterMs = 0;
        foreach ($keys as $key) {
            $hit = $this->limiter->hit($key, $windowMs);
            if ($hit->count > $max) {
                $retryAfterMs = max($retryAfterMs, $hit->resetsInMilliseconds);
            }
        }
        if ($retryAfterMs > 0) {
            throw new AppException(
                ErrorCode::RATE_LIMITED,
                Response::HTTP_TOO_MANY_REQUESTS,
                [],
                [HttpHeader::RETRY_AFTER => (string) max(1, Duration::millisecondsToSecondsCeil($retryAfterMs))],
            );
        }

        return $next($request);
    }
}
