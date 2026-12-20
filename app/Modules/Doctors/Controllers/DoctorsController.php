<?php

namespace App\Modules\Doctors\Controllers;

use App\Infrastructure\Http\Resources\CursorPageResource;
use App\Modules\Doctors\Entities\Doctor;
use App\Modules\Doctors\Requests\CreateDoctorRequest;
use App\Modules\Doctors\Requests\ListDoctorsRequest;
use App\Modules\Doctors\Requests\UpdateDoctorRequest;
use App\Modules\Doctors\Resources\DoctorResource;
use App\Modules\Doctors\Services\DoctorsService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class DoctorsController
{
    public function __construct(private readonly DoctorsService $doctors) {}

    /** List doctors, optionally filtered by specialty. */
    public function index(ListDoctorsRequest $request): CursorPageResource
    {
        return new CursorPageResource(
            $this->doctors->list($request->specialtyId(), $request->size(), $request->cursor()),
            fn (Doctor $d): DoctorResource => new DoctorResource($d),
        );
    }

    /** Get one doctor's profile. */
    public function show(string $doctorId): DoctorResource
    {
        return new DoctorResource($this->doctors->get($doctorId));
    }

    /** Create a doctor account and profile (admin). */
    public function store(CreateDoctorRequest $request): JsonResponse
    {
        $doctor = $this->doctors->create(
            $request->email(),
            $request->password(),
            $request->displayName(),
            $request->specialtyId(),
        );

        return (new DoctorResource($doctor))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** Update a doctor's display name or specialty (admin). */
    public function update(UpdateDoctorRequest $request, string $doctorId): DoctorResource
    {
        return new DoctorResource($this->doctors->update($doctorId, $request->displayName(), $request->specialtyId()));
    }
}
