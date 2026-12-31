<?php

namespace App\Actions\Amenities;

use App\Enums\AmenityIcon;
use App\Models\Amenity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits an amenity of the catalog. A new one goes last.
 */
class SaveAmenity
{
    /**
     * @param  array{name?: mixed, icon?: mixed}  $input
     *
     * @throws ValidationException on "name" or "icon"
     */
    public function handle(?Amenity $amenity, array $input): Amenity
    {
        $input['name'] = is_string($input['name'] ?? null) ? trim($input['name']) : null;

        /** @var array{name: string, icon: string} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:60', Rule::unique('amenities', 'name')->ignore($amenity?->id)],
            'icon' => ['required', Rule::enum(AmenityIcon::class)],
        ], [
            'name.unique' => __('There is already an amenity with that name.'),
        ])->validate();

        $amenity ??= new Amenity;

        $amenity->forceFill([
            'name' => $validated['name'],
            'icon' => AmenityIcon::from($validated['icon']),
        ]);

        if (! $amenity->exists) {
            $amenity->sort_order = (int) Amenity::query()->max('sort_order') + 1;
        }

        try {
            $amenity->save();
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same name between the validation and this write.
            throw ValidationException::withMessages(['name' => __('There is already an amenity with that name.')]);
        }

        return $amenity;
    }
}
