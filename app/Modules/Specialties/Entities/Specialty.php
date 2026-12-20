<?php

namespace App\Modules\Specialties\Entities;

final readonly class Specialty
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
