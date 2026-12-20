<?php

namespace App\Modules\Appointments\Entities;

use App\Support\Filtering\SortOrder;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;

/** Allowlisted list filters; `from`/`to` apply to the slot start. */
final readonly class AppointmentFilters
{
    public function __construct(
        public ?AppointmentStatus $status,
        public ?CarbonImmutable $from,
        public ?CarbonImmutable $to,
        public ?string $doctorId,
        public ?string $patientId,
        public SortOrder $sort,
    ) {}

    /** @return array<string, ?string> canonical form, used to bind cursors to these filters */
    public function toArray(): array
    {
        return [
            'status' => $this->status?->value,
            'from' => IsoTime::formatNullable($this->from),
            'to' => IsoTime::formatNullable($this->to),
            'doctorId' => $this->doctorId,
            'patientId' => $this->patientId,
            'sort' => $this->sort->canonical(),
        ];
    }
}
