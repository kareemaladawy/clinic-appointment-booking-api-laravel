<?php

namespace App\Infrastructure\Errors;

use RuntimeException;

/**
 * An expected failure with a stable code. Rendered as the error envelope and never reported
 * as an application error.
 */
final class AppException extends RuntimeException
{
    /**
     * @param  list<ErrorDetail>  $details
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly int $status,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($errorCode->message());
    }

    public static function forField(ErrorCode $code, int $status, string $field): self
    {
        return new self($code, $status, [new ErrorDetail($field, $code->message())]);
    }
}
