<?php

namespace App\Modules\Appointments;

use App\Infrastructure\Auth\Ownership\OwnershipResolver;
use App\Infrastructure\Auth\Principal;
use App\Modules\Appointments\Services\AppointmentsService;

final class AppointmentOwnershipResolver implements OwnershipResolver
{
    public function __construct(private readonly AppointmentsService $appointments) {}

    public function isOwner(Principal $principal, string $resourceId): bool
    {
        return $this->appointments->isOwner($principal, $resourceId);
    }
}
