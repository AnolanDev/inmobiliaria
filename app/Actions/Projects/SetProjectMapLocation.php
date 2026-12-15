<?php

namespace App\Actions\Projects;

use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The project's point on the map: both coordinates or none (the
 * projects_coordinates_valid CHECK says the same).
 */
class SetProjectMapLocation
{
    /**
     * @throws ValidationException
     */
    public function handle(Project $project, ?string $latitude, ?string $longitude): void
    {
        $input = [
            'latitude' => $latitude === '' ? null : $latitude,
            'longitude' => $longitude === '' ? null : $longitude,
        ];

        /** @var array{latitude: string|null, longitude: string|null} $validated */
        $validated = Validator::make($input, [
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ])->validate();

        $project->forceFill([
            'latitude' => $validated['latitude'] === null ? null : round((float) $validated['latitude'], 7),
            'longitude' => $validated['longitude'] === null ? null : round((float) $validated['longitude'], 7),
        ])->save();
    }
}
