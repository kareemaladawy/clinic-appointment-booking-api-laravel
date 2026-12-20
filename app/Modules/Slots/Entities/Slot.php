<?php

namespace App\Modules\Slots\Entities;

use Carbon\CarbonImmutable;

final readonly class Slot
{
    public function __construct(
        public string $id,
        public string $doctorId,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}
}
