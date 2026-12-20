<?php

namespace App\Modules\Auth\Entities;

use Carbon\CarbonImmutable;

final readonly class TokenPair
{
    public function __construct(
        public string $accessToken,
        public int $accessTokenExpiresIn,
        public string $refreshToken,
        public CarbonImmutable $refreshTokenExpiresAt,
    ) {}
}
