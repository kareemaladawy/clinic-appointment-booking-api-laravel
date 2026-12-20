<?php

namespace App\Modules\Slots\Entities;

use Carbon\CarbonImmutable;

/** Optional [from, to) filter on slot start. */
final readonly class SlotRange
{
    public function __construct(
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
    ) {}
}
