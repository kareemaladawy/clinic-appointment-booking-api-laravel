<?php

namespace App\Infrastructure\Logging;

use App\Infrastructure\Errors\AppException;
use App\Infrastructure\Errors\ErrorCode;
use DateTimeZone;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\LogRecord;
use Throwable;

/**
 * One JSON object per line:
 * { level, time, message, context, correlationId?, userId?, ...metadata, err? }.
 * Exceptions (Laravel passes them as `exception`) are written under `err` with type,
 * message, stack and the stable error code.
 */
final class JsonLogFormatter extends NormalizerFormatter
{
    private const TIME_FORMAT = 'Y-m-d\TH:i:s.v\Z';

    private const LARAVEL_EXCEPTION_KEY = 'exception';

    public function format(LogRecord $record): string
    {
        $context = $record->context;
        $line = [
            'level' => strtolower($record->level->getName()),
            'time' => $record->datetime->setTimezone(new DateTimeZone('UTC'))->format(self::TIME_FORMAT),
            'message' => $record->message,
            LogContextKey::CONTEXT => $context[LogContextKey::CONTEXT] ?? $record->channel,
        ];
        foreach ([LogContextKey::CORRELATION_ID, LogContextKey::USER_ID] as $key) {
            if (isset($record->extra[$key])) {
                $line[$key] = $record->extra[$key];
            }
        }

        $error = $context[LogContextKey::ERROR] ?? $context[self::LARAVEL_EXCEPTION_KEY] ?? null;
        unset($context[LogContextKey::CONTEXT], $context[LogContextKey::ERROR], $context[self::LARAVEL_EXCEPTION_KEY]);

        $normalized = $this->normalize($context);
        if (is_array($normalized)) {
            $line += $normalized;
        }
        if ($error instanceof Throwable) {
            $line[LogContextKey::ERROR] = self::error($error);
        } elseif ($error !== null) {
            $line[LogContextKey::ERROR] = $this->normalize($error);
        }

        return $this->toJson($line, true)."\n";
    }

    /** @return array{type: string, message: string, stack: string, code: string} */
    private static function error(Throwable $e): array
    {
        return [
            'type' => $e::class,
            'message' => $e->getMessage(),
            'stack' => $e->getTraceAsString(),
            'code' => $e instanceof AppException ? $e->errorCode->value : ErrorCode::INTERNAL_ERROR->value,
        ];
    }
}
