<?php

namespace App\Infrastructure\Errors;

/** One entry of the envelope's `details` array; `field` names the offending input. */
final readonly class ErrorDetail
{
    public function __construct(
        public string $field,
        public string $message,
    ) {}

    /** @return array{field: string, message: string} */
    public function toArray(): array
    {
        return ['field' => $this->field, 'message' => $this->message];
    }
}
