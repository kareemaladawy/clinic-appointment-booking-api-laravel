<?php

namespace App\Infrastructure\Auth\Ownership;

use App\Infrastructure\Auth\Principal;

/** Implemented by each feature module; calls that module's SERVICE (an EXISTS query). */
interface OwnershipResolver
{
    public function isOwner(Principal $principal, string $resourceId): bool;
}
