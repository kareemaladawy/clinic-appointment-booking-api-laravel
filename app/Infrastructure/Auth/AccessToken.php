<?php

namespace App\Infrastructure\Auth;

final readonly class AccessToken
{
    public function __construct(
        public string $token,
        public int $expiresInSeconds,
    ) {}
}
