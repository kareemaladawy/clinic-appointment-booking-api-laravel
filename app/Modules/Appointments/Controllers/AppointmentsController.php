<?php

namespace App\Modules\Appointments\Controllers;

use App\Infrastructure\Auth\Principal;
use App\Infrastructure\Constants\UserRole;
use App\Infrastructure\Http\Resources\CursorPageResource;
use App\Modules\Appointments\Entities\AppointmentScope;
use App\Modules\Appointments\Entities\AppointmentView;
use App\Modules\Appointments\Requests\BookAppointmentRequest;
use App\Modules\Appointments\Requests\ListAppointmentsRequest;
use App\Modules\Appointments\Requests\RescheduleAppointmentRequest;
use App\Modules\Appointments\Resources\AppointmentResource;
use App\Modules\Appointments\Resources\RescheduleResource;
use App\Modules\Appointments\Services\AppointmentsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AppointmentsController
{
    public function __construct(private readonly AppointmentsService $appointments) {}

    /** Book a free slot (patient). Honors Idempotency-Key. */
    public function store(BookAppointmentRequest $request): JsonResponse
    {
        $principal = Principal::fromRequest($request);
        $view = $this->appointments->book($principal->userId, $request->slotId());

        return (new AppointmentResource($view, false))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** List the caller's appointments: own (patient), on own slots (doctor), or all (admin). */
    public function index(ListAppointmentsRequest $request): CursorPageResource
    {
        $principal = Principal::fromRequest($request);
        $includePatient = self::includesPatient($principal);

        return new CursorPageResource(
            $this->appointments->list(AppointmentScope::forPrincipal($principal), $request->filters(), $request->size(), $request->cursor()),
            fn (AppointmentView $a): AppointmentResource => new AppointmentResource($a, $includePatient),
        );
    }

    /** Get one appointment the caller may see. */
    public function show(Request $request, string $appointmentId): AppointmentResource
    {
        return new AppointmentResource(
            $this->appointments->get($appointmentId),
            self::includesPatient(Principal::fromRequest($request)),
        );
    }

    /** Cancel an upcoming appointment (patient). Honors Idempotency-Key. */
    public function cancel(string $appointmentId): AppointmentResource
    {
        return new AppointmentResource($this->appointments->cancel($appointmentId), false);
    }

    /** Move an upcoming appointment to another free slot, atomically (patient). Honors Idempotency-Key. */
    public function reschedule(RescheduleAppointmentRequest $request, string $appointmentId): RescheduleResource
    {
        $principal = Principal::fromRequest($request);

        return new RescheduleResource($this->appointments->reschedule($principal->userId, $appointmentId, $request->slotId()));
    }

    private static function includesPatient(Principal $principal): bool
    {
        return ! $principal->is(UserRole::Patient);
    }
}
