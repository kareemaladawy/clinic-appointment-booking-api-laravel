<?php

namespace App\Modules\Slots\Entities;

/** A slot as its doctor (or an admin) sees it: with its booking state. */
final readonly class OwnSlot
{
    public function __construct(
        public Slot $slot,
        public ?string $activeAppointmentId,
    ) {}

    public function isBooked(): bool
    {
        return $this->activeAppointmentId !== null;
    }
}
