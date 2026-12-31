<?php

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\ProjectTravelTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Replaces a project's travel times with the given list, in its order (at
 * most 8). Administrators and editors; the project form calls it inside
 * the project's transaction.
 */
class SetProjectTravelTimes
{
    /**
     * @param  list<array{place: string, minutes: int|string}>  $travelTimes
     *
     * @throws ValidationException on "travel_times" or "travel_times.{i}.{field}"
     */
    public function handle(Project $project, array $travelTimes): void
    {
        $travelTimes = array_map(fn (array $row): array => ['place' => trim($row['place']), 'minutes' => $row['minutes']], $travelTimes);

        Validator::make(['travel_times' => $travelTimes], [
            'travel_times' => ['array', 'max:'.ProjectTravelTime::MAX],
            'travel_times.*.place' => ['required', 'string', 'max:80'],
            'travel_times.*.minutes' => ['required', 'integer', 'between:1,1440'],
        ], [
            'travel_times.max' => __('Up to :max travel times.', ['max' => ProjectTravelTime::MAX]),
        ], [
            'travel_times.*.place' => __('place'),
            'travel_times.*.minutes' => __('minutes'),
        ])->validate();

        DB::transaction(function () use ($project, $travelTimes): void {
            ProjectTravelTime::query()->where('project_id', $project->id)->delete();

            foreach ($travelTimes as $index => $row) {
                (new ProjectTravelTime)->forceFill([
                    'project_id' => $project->id,
                    'place' => $row['place'],
                    'minutes' => (int) $row['minutes'],
                    'sort_order' => $index + 1,
                ])->save();
            }
        });

        $project->unsetRelation('travelTimes');
    }
}
