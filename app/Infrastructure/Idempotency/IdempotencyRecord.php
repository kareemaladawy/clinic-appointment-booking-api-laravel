<?php

namespace App\Infrastructure\Idempotency;

final readonly class IdempotencyRecord
{
    public const STATE_PENDING = 'pending';

    public const STATE_DONE = 'done';

    public function __construct(
        public string $state,
        public string $fingerprint,
        public ?int $status = null,
        public ?string $body = null,
    ) {}

    public function isPending(): bool
    {
        return $this->state === self::STATE_PENDING;
    }

    public function toJson(): string
    {
        return json_encode(
            ['state' => $this->state, 'fp' => $this->fingerprint, 'status' => $this->status, 'body' => $this->body],
            JSON_THROW_ON_ERROR,
        );
    }

    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! is_string($data['state'] ?? null) || ! is_string($data['fp'] ?? null)) {
            return null;
        }

        return new self(
            $data['state'],
            $data['fp'],
            is_int($data['status'] ?? null) ? $data['status'] : null,
            is_string($data['body'] ?? null) ? $data['body'] : null,
        );
    }
}
