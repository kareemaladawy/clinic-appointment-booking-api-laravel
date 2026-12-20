<?php

namespace App\Infrastructure\Logging;

/** Keys stored in Laravel's request Context; they appear on every log line and queued job. */
final class LogContextKey
{
    public const CORRELATION_ID = 'correlationId';

    public const USER_ID = 'userId';

    /** Record field naming the class or area that emitted the log. */
    public const CONTEXT = 'context';

    public const ERROR = 'err';
}
