<?php

namespace App\Support\Legacy;

use App\Models\Department;
use App\Models\Municipality;
use Illuminate\Support\Str;

/**
 * The DIVIPOLA municipality a pair of free texts (city and department) of
 * the previous website names: compared without accents, case or
 * punctuation ("Bogota D.C." is "Bogotá, D.C."), and only within the
 * department. Loaded once.
 */
final class LegacyPlaces
{
    /** @var array<string, array<string, int>>|null department => municipality => id */
    private ?array $index = null;

    public function municipalityId(?string $city, ?string $state): ?int
    {
        $this->index ??= $this->load();

        return $this->index[self::key($state ?? '')][self::key($city ?? '')] ?? null;
    }

    public static function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
    }

    /**
     * @return array<string, array<string, int>>
     */
    private function load(): array
    {
        $departments = Department::query()->pluck('name', 'id');
        $index = [];

        foreach (Municipality::query()->get(['id', 'name', 'department_id']) as $municipality) {
            $index[self::key((string) $departments[$municipality->department_id])][self::key($municipality->name)] = $municipality->id;
        }

        return $index;
    }
}
