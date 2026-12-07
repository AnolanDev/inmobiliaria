<?php

namespace App\Actions\Amenities;

use App\Models\Amenity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an amenity that no project uses. One in use is deactivated
 * instead; the foreign key of amenity_project refuses it as well.
 */
class DeleteAmenity
{
    /** MariaDB: a foreign key restricts the delete. */
    private const ROW_IS_REFERENCED = 1451;

    /**
     * @throws ValidationException on "amenity" when a project uses it
     */
    public function handle(Amenity $amenity): void
    {
        try {
            DB::transaction(function () use ($amenity): void {
                $locked = Amenity::query()->whereKey($amenity->id)->lockForUpdate()->firstOrFail();
                $projects = $locked->projects()->count();

                if ($projects > 0) {
                    throw self::inUse($projects);
                }

                $locked->delete();
            });
        } catch (QueryException $exception) {
            // A project took it between the check and the delete.
            if ((int) ($exception->errorInfo[1] ?? 0) === self::ROW_IS_REFERENCED) {
                throw self::inUse($amenity->projects()->count());
            }

            throw $exception;
        }
    }

    private static function inUse(int $projects): ValidationException
    {
        return ValidationException::withMessages([
            'amenity' => trans_choice('{1} One project uses this amenity: deactivate it instead.|[2,*] :count projects use this amenity: deactivate it instead.', $projects),
        ]);
    }
}
