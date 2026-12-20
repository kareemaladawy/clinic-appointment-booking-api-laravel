<?php

namespace App\Infrastructure\Errors;

use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Maps every exception to the error envelope. Unknown failures become INTERNAL_ERROR with no
 * stack trace or SQL in the body (they are logged in full by the reporter instead).
 */
final class ExceptionRenderer
{
    public function render(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof AppException => ErrorResponseFactory::fromException($e),
            $e instanceof ValidationException => ErrorResponseFactory::make(
                ErrorCode::VALIDATION_FAILED,
                Response::HTTP_BAD_REQUEST,
                self::validationDetails($e),
            ),
            $e instanceof NotFoundHttpException => ErrorResponseFactory::make(ErrorCode::ROUTE_NOT_FOUND, Response::HTTP_NOT_FOUND),
            $e instanceof MethodNotAllowedHttpException => ErrorResponseFactory::make(
                ErrorCode::METHOD_NOT_ALLOWED,
                Response::HTTP_METHOD_NOT_ALLOWED,
                [],
                $e->getHeaders(),
            ),
            $e instanceof PostTooLargeException => ErrorResponseFactory::make(ErrorCode::PAYLOAD_TOO_LARGE, Response::HTTP_REQUEST_ENTITY_TOO_LARGE),
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === Response::HTTP_SERVICE_UNAVAILABLE => ErrorResponseFactory::make(
                ErrorCode::SERVICE_UNAVAILABLE,
                Response::HTTP_SERVICE_UNAVAILABLE,
            ),
            default => ErrorResponseFactory::make(ErrorCode::INTERNAL_ERROR, Response::HTTP_INTERNAL_SERVER_ERROR),
        };
    }

    /** @return list<ErrorDetail> one entry per invalid field */
    private static function validationDetails(ValidationException $e): array
    {
        $details = [];
        foreach ($e->errors() as $field => $messages) {
            $details[] = new ErrorDetail((string) $field, (string) ($messages[0] ?? ErrorCode::VALIDATION_FAILED->message()));
        }

        return $details;
    }
}
