<?php

namespace App\Modules\Doctors\Entities;

/** A doctor profile joined with its specialty. `id` is the doctor's user id. */
final readonly class Doctor
{
    public function __construct(
        public string $id,
        public string $displayName,
        public ?string $slug,
        public string $specialtyId,
        public string $specialtyName,
    ) {}
}
