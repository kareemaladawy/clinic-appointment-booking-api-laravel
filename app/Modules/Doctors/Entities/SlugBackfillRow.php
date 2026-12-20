<?php

namespace App\Modules\Doctors\Entities;

final readonly class SlugBackfillRow
{
    public function __construct(
        public string $userId,
        public string $displayName,
    ) {}
}
