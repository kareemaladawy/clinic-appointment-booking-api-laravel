<?php

namespace App\Modules\Slots;

use App\Infrastructure\Auth\Ownership\OwnershipResolver;
use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\UserRole;
use App\Modules\Slots\Services\SlotsService;

/** A doctor owns their own live slots. */
final class SlotOwnershipResolver implements OwnershipResolver
{
    public function __construct(private readonly SlotsService $slots) {}

    public function isOwner(Principal $principal, string $resourceId): bool
    {
        return $principal->is(UserRole::Doctor) && $this->slots->isOwnedBy($resourceId, $principal->userId);
    }
}
