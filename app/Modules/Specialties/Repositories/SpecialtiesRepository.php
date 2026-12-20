<?php

namespace App\Modules\Specialties\Repositories;

use App\Infrastructure\Pagination\PageRequest;
use App\Modules\Specialties\Entities\Specialty;
use Illuminate\Database\ConnectionInterface;

class SpecialtiesRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function insert(string $id, string $name): Specialty
    {
        $this->db->table('specialties')->insert(['id' => $id, 'name' => $name]);

        return new Specialty($id, $name);
    }

    public function exists(string $id): bool
    {
        return $this->db->table('specialties')->where('id', $id)->exists();
    }

    /** @return list<Specialty> up to size + 1 rows, ordered by (name, id) */
    public function list(PageRequest $page): array
    {
        $query = $this->db->table('specialties')
            ->select(['id', 'name'])
            ->orderBy('name')
            ->orderBy('id')
            ->limit($page->fetchLimit());
        if ($page->after !== null) {
            $query->whereRaw('(name, id) > (?, ?::uuid)', [$page->after->sortValue, $page->after->id]);
        }

        return array_values($query->get()->map(fn (object $r): Specialty => new Specialty($r->id, $r->name))->all());
    }
}
