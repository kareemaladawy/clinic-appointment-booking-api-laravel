<?php

namespace App\Infrastructure\Errors;

use App\Infrastructure\Logging\LogContextKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;

/** Builds the one error envelope: { statusCode, code, message, correlationId, details? }. */
final class ErrorResponseFactory
{
    /**
     * @param  list<ErrorDetail>  $details
     * @param  array<string, string>  $headers
     */
    public static function make(ErrorCode $code, int $status, array $details = [], array $headers = []): JsonResponse
    {
        $body = [
            'statusCode' => $status,
            'code' => $code->value,
            'message' => $code->message(),
            'correlationId' => Context::get(LogContextKey::CORRELATION_ID),
        ];
        if ($details !== []) {
            $body['details'] = array_map(fn (ErrorDetail $d): array => $d->toArray(), $details);
        }

        return new JsonResponse($body, $status, $headers);
    }

    public static function fromException(AppException $e): JsonResponse
    {
        return self::make($e->errorCode, $e->status, $e->details, $e->headers);
    }
}
