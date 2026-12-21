<?php

namespace App\Modules\Doctors\Repositories;

use App\Infrastructure\Pagination\PageRequest;
use App\Modules\Doctors\Entities\Doctor;
use App\Modules\Doctors\Entities\SlugBackfillRow;
use App\Support\Time\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class DoctorsRepository
{
    private const VIEW_COLUMNS = [
        'd.user_id', 'd.display_name', 'd.slug', 'sp.id AS specialty_id', 'sp.name AS specialty_name',
    ];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function insert(string $userId, string $specialtyId, string $displayName, string $slug): void
    {
        $this->db->table('doctors')->insert([
            'user_id' => $userId,
            'specialty_id' => $specialtyId,
            'display_name' => $displayName,
            'slug' => $slug,
        ]);
    }

    /** @param array{display_name?: string, specialty_id?: string} $changes */
    public function update(string $userId, array $changes, CarbonImmutable $now): bool
    {
        return $this->db->table('doctors')
            ->where('user_id', $userId)
            ->update($changes + ['updated_at' => IsoTime::format($now)]) > 0;
    }

    public function exists(string $userId): bool
    {
        return $this->db->table('doctors')->where('user_id', $userId)->exists();
    }

    /**
     * Row lock that serializes one doctor's slot creations (research B3). FOR NO KEY UPDATE
     * conflicts with itself but not with the FOR KEY SHARE taken by FK checks.
     */
    public function lockNoKeyUpdate(string $userId): bool
    {
        return $this->db->table('doctors')->select(['user_id'])->where('user_id', $userId)->lock('FOR NO KEY UPDATE')->first() !== null;
    }

    public function find(string $userId): ?Doctor
    {
        $row = $this->view()->where('d.user_id', $userId)->first();

        return $row === null ? null : self::toDoctor($row);
    }

    /** @return list<Doctor> up to size + 1 rows, ordered by (display_name, user_id) */
    public function list(?string $specialtyId, PageRequest $page): array
    {
        $query = $this->view()->orderBy('d.display_name')->orderBy('d.user_id')->limit($page->fetchLimit());
        if ($specialtyId !== null) {
            $query->where('d.specialty_id', $specialtyId);
        }
        if ($page->after !== null) {
            $query->whereRaw('(d.display_name, d.user_id) > (?, ?::uuid)', [$page->after->sortValue, $page->after->id]);
        }

        return array_values($query->get()->map(self::toDoctor(...))->all());
    }

    /**
     * Slugs equal to $base or starting with "$base-" (slugs are [a-z0-9-], so no LIKE escaping).
     *
     * @return list<string>
     */
    public function slugsStartingWith(string $base): array
    {
        return array_values($this->db->table('doctors')
            ->where('slug', $base)
            ->orWhere('slug', 'like', $base.'-%')
            ->pluck('slug')
            ->map(fn (mixed $s): string => (string) $s)
            ->all());
    }

    /** @return list<SlugBackfillRow> keyset batch of doctors still missing a slug */
    public function missingSlugBatch(?string $afterUserId, int $limit): array
    {
        $query = $this->db->table('doctors')
            ->select(['user_id', 'display_name'])
            ->whereNull('slug')
            ->orderBy('user_id')
            ->limit($limit);
        if ($afterUserId !== null) {
            $query->where('user_id', '>', $afterUserId);
        }

        return array_values($query->get()->map(fn (object $r): SlugBackfillRow => new SlugBackfillRow($r->user_id, $r->display_name))->all());
    }

    public function setSlugIfMissing(string $userId, string $slug): void
    {
        $this->db->table('doctors')->where('user_id', $userId)->whereNull('slug')->update(['slug' => $slug]);
    }

    private function view(): Builder
    {
        return $this->db->table('doctors AS d')
            ->join('specialties AS sp', 'sp.id', '=', 'd.specialty_id')
            ->select(self::VIEW_COLUMNS);
    }

    private static function toDoctor(object $row): Doctor
    {
        return new Doctor($row->user_id, $row->display_name, $row->slug, $row->specialty_id, $row->specialty_name);
    }
}
