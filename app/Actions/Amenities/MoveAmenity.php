<?php

namespace App\Actions\Amenities;

use App\Models\Amenity;
use Illuminate\Support\Facades\DB;

/**
 * Moves an amenity to a position in the catalog (0 = first) and renumbers
 * the rest, as wire:sort reports a drag.
 */
class MoveAmenity
{
    public function handle(Amenity $amenity, int $position): void
    {
        DB::transaction(function () use ($amenity, $position): void {
            // The whole catalog is small: locking it keeps two drags from mixing.
            $ids = Amenity::query()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->pluck('id')
                ->reject(fn (int $id): bool => $id === $amenity->id)->values()->all();
            array_splice($ids, max(0, min($position, count($ids))), 0, [$amenity->id]);

            foreach ($ids as $order => $id) {
                Amenity::query()->whereKey($id)->update(['sort_order' => $order + 1]);
            }
        });
    }
}
