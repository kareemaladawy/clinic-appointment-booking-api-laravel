<?php

namespace App\Modules\Specialties\Controllers;

use App\Infrastructure\Http\Resources\CursorPageResource;
use App\Modules\Specialties\Entities\Specialty;
use App\Modules\Specialties\Requests\CreateSpecialtyRequest;
use App\Modules\Specialties\Requests\ListSpecialtiesRequest;
use App\Modules\Specialties\Resources\SpecialtyResource;
use App\Modules\Specialties\Services\SpecialtiesService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class SpecialtiesController
{
    public function __construct(private readonly SpecialtiesService $specialties) {}

    /** List specialties, sorted by name. */
    public function index(ListSpecialtiesRequest $request): CursorPageResource
    {
        return new CursorPageResource(
            $this->specialties->list($request->size(), $request->cursor()),
            fn (Specialty $s): SpecialtyResource => new SpecialtyResource($s),
        );
    }

    /** Create a specialty (admin). */
    public function store(CreateSpecialtyRequest $request): JsonResponse
    {
        return (new SpecialtyResource($this->specialties->create($request->name())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
