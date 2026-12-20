<?php

namespace App\Modules\Slots\Controllers;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Http\Resources\CursorPageResource;
use App\Modules\Slots\Entities\OwnSlot;
use App\Modules\Slots\Entities\Slot;
use App\Modules\Slots\Requests\CreateSlotRequest;
use App\Modules\Slots\Requests\ListFreeSlotsRequest;
use App\Modules\Slots\Requests\ListOwnSlotsRequest;
use App\Modules\Slots\Resources\OwnSlotResource;
use App\Modules\Slots\Resources\SlotResource;
use App\Modules\Slots\Services\SlotsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as EmptyResponse;
use Symfony\Component\HttpFoundation\Response;

final class SlotsController
{
    public function __construct(private readonly SlotsService $slots) {}

    /** Create an availability slot for the calling doctor. */
    public function store(CreateSlotRequest $request): JsonResponse
    {
        $doctorId = Principal::fromRequest($request)->userId;
        $slot = $this->slots->create($doctorId, $request->startsAt(), $request->endsAt());

        return (new SlotResource($slot))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** List slots with booking state: a doctor's own, or every doctor's for admins. */
    public function index(ListOwnSlotsRequest $request): CursorPageResource
    {
        $principal = Principal::fromRequest($request);
        $scope = $principal->is(UserRole::Doctor) ? $principal->userId : null;

        return new CursorPageResource(
            $this->slots->listWithBookingState($scope, $request->doctorId(), $request->range(), $request->size(), $request->cursor()),
            fn (OwnSlot $s): OwnSlotResource => new OwnSlotResource($s),
        );
    }

    /** Delete one of the calling doctor's free slots. */
    public function destroy(string $slotId): EmptyResponse
    {
        $this->slots->delete($slotId);

        return new EmptyResponse(null, Response::HTTP_NO_CONTENT);
    }

    /** List a doctor's free future slots in a date range. */
    public function free(ListFreeSlotsRequest $request, string $doctorId): CursorPageResource
    {
        return new CursorPageResource(
            $this->slots->listFree($doctorId, $request->from(), $request->to(), $request->size(), $request->cursor()),
            fn (Slot $s): SlotResource => new SlotResource($s),
        );
    }
}
