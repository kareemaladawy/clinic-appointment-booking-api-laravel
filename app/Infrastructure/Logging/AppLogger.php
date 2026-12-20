<?php

namespace App\Infrastructure\Logging;

use Illuminate\Support\Facades\Log;

/**
 * Logger bound to a context name, so each record says where it came from:
 * AppLogger::for(self::class)->info('Slot created', ['slotId' => $id]).
 * Put errors under the `err` key.
 */
final class AppLogger
{
    private function __construct(private readonly string $context) {}

    public static function for(string $context): self
    {
        $short = strrchr($context, '\\');

        return new self($short === false ? $context : substr($short, 1));
    }

    /** @param array<string, mixed> $meta */
    public function debug(string $message, array $meta = []): void
    {
        Log::debug($message, $this->with($meta));
    }

    /** @param array<string, mixed> $meta */
    public function info(string $message, array $meta = []): void
    {
        Log::info($message, $this->with($meta));
    }

    /** @param array<string, mixed> $meta */
    public function warning(string $message, array $meta = []): void
    {
        Log::warning($message, $this->with($meta));
    }

    /** @param array<string, mixed> $meta */
    public function error(string $message, array $meta = []): void
    {
        Log::error($message, $this->with($meta));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function with(array $meta): array
    {
        return [LogContextKey::CONTEXT => $this->context] + $meta;
    }
}
