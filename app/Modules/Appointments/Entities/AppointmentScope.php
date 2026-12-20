<?php

namespace App\Modules\Appointments\Entities;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\UserRole;

/**
 * Which appointments a caller may list (FR-028): a patient their own, a doctor those on their
 * slots, an admin all. Built from the authenticated identity by the controller; the service only
 * applies it as a filter and makes no access decision.
 */
final readonly class AppointmentScope
{
    private function __construct(
        public ?string $patientId,
        public ?string $doctorId,
    ) {}

    public static function forPrincipal(Principal $principal): self
    {
        return match ($principal->role) {
            UserRole::Patient => new self($principal->userId, null),
            UserRole::Doctor => new self(null, $principal->userId),
            UserRole::Admin => new self(null, null),
        };
    }

    /** @return array{patientId: ?string, doctorId: ?string} */
    public function toArray(): array
    {
        return ['patientId' => $this->patientId, 'doctorId' => $this->doctorId];
    }
}
