<?php

namespace App\Actions\Amenities;

use App\Models\Amenity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Not on the list? Add an amenity" from the project form: returns the
 * amenity of the catalog with that name, or creates it. The comparison
 * ignores case and accents (the column's utf8mb4_unicode_ci collation), so
 * "PISCINÁ" finds "Piscina". An existing one that was deactivated is
 * activated again, since an administrator just asked for it. An existing
 * one keeps its icon.
 *
 * Two administrators adding the same new name at once may deadlock on the
 * gap lock: the transaction is retried, and the retry finds the amenity the
 * other one created.
 */
class FindOrCreateAmenity
{
    public function __construct(private SaveAmenity $saveAmenity, private SetAmenityActive $setAmenityActive) {}

    /**
     * @param  array{name?: mixed, icon?: mixed}  $input
     * @return array{amenity: Amenity, outcome: 'created'|'existing'|'reactivated'}
     *
     * @throws ValidationException on "name" or "icon"
     */
    public function handle(array $input): array
    {
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';

        return DB::transaction(function () use ($name, $input): array {
            $existing = $name === ''
                ? null
                : Amenity::query()->where('name', $name)->lockForUpdate()->first();

            if ($existing === null) {
                return ['amenity' => $this->saveAmenity->handle(null, $input), 'outcome' => 'created'];
            }

            if ($existing->is_active) {
                return ['amenity' => $existing, 'outcome' => 'existing'];
            }

            $this->setAmenityActive->handle($existing, true);

            return ['amenity' => $existing, 'outcome' => 'reactivated'];
        }, attempts: 3);
    }
}
