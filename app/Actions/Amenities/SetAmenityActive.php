<?php

namespace App\Actions\Amenities;

use App\Models\Amenity;

/**
 * Activates or deactivates an amenity. Deactivating only takes it out of
 * the choices for projects: the projects that have it keep it.
 */
class SetAmenityActive
{
    public function handle(Amenity $amenity, bool $active): void
    {
        $amenity->forceFill(['is_active' => $active])->save();
    }
}
