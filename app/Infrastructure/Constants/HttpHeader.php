<?php

namespace App\Infrastructure\Constants;

final class HttpHeader
{
    public const AUTHORIZATION = 'Authorization';

    public const CONTENT_TYPE = 'Content-Type';

    public const CONTENT_LENGTH = 'Content-Length';

    public const REQUEST_ID = 'X-Request-Id';

    public const IDEMPOTENCY_KEY = 'Idempotency-Key';

    public const IDEMPOTENCY_REPLAYED = 'Idempotency-Replayed';

    public const RETRY_AFTER = 'Retry-After';

    public const BEARER_PREFIX = 'Bearer ';
}
