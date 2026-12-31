<?php

namespace App\Actions\Projects;

use App\Enums\AmenityStatus;
use App\Models\Amenity;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sets a project's amenities (replaces the previous choice): in the order
 * given, each with its status. Only active amenities may be added; one the
 * project already has stays even if it was deactivated since.
 */
class SetProjectAmenities
{
    /** MariaDB: the referenced row does not exist (an amenity deleted meanwhile). */
    private const REFERENCED_ROW_IS_MISSING = 1452;

    /**
     * @param  list<array{amenity_id: int|string, status: string}>  $amenities  in the project's order
     *
     * @throws ValidationException on "amenities"
     */
    public function handle(Project $project, array $amenities): void
    {
        /** @var array{amenities: list<array{amenity_id: int|string, status: string}>} $validated */
        $validated = Validator::make(['amenities' => $amenities], [
            'amenities' => ['list'],
            'amenities.*.amenity_id' => ['required', 'integer', 'distinct', Rule::exists('amenities', 'id')],
            'amenities.*.status' => ['required', Rule::enum(AmenityStatus::class)],
        ])->validate();

        try {
            $this->save($project, $validated['amenities']);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== self::REFERENCED_ROW_IS_MISSING) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'amenities' => __('One of these amenities no longer exists. Reload the page and try again.'),
            ]);
        }

        $project->unsetRelation('amenities');
    }

    /**
     * @param  list<array{amenity_id: int|string, status: string}>  $amenities
     *
     * @throws ValidationException on "amenities"
     * @throws QueryException when an amenity is deleted before the write
     */
    private function save(Project $project, array $amenities): void
    {
        DB::transaction(function () use ($project, $amenities): void {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $current = $locked->amenities()->pluck('amenities.id')->all();
            $ids = array_map(fn (array $row): int => (int) $row['amenity_id'], $amenities);

            $inactive = Amenity::query()
                ->whereIn('id', array_diff($ids, $current))
                ->where('is_active', false)
                ->pluck('name');

            if ($inactive->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'amenities' => __('These amenities are no longer offered: :names.', ['names' => $inactive->implode(', ')]),
                ]);
            }

            $sync = [];

            foreach ($amenities as $order => $row) {
                $sync[(int) $row['amenity_id']] = ['status' => $row['status'], 'sort_order' => $order + 1];
            }

            $locked->amenities()->sync($sync);
        });
    }
}
