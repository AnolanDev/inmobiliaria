<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Moves an advisor in the manual order of the advisors page ("Orden en el
 * sitio") and renumbers the rest: to a position (0 = first), as wire:sort
 * reports a drag, or some places up or down, as the "Subir" and "Bajar"
 * buttons ask. Private advisors have their place too. updated_at stays: the
 * order is no change of the profile. The order of each project
 * (advisor_project.sort_order) is another one and does not change.
 */
class MoveAdvisor
{
    public function handle(Advisor $advisor, int $position): void
    {
        $this->reorder($advisor, fn (int $current): int => $position);
    }

    /**
     * Negative places go up. Counted on the locked list, so a move by
     * another administrator in between is taken into account.
     */
    public function step(Advisor $advisor, int $places): void
    {
        $this->reorder($advisor, fn (int $current): int => $current + $places);
    }

    /**
     * @param  Closure(int): int  $target  the new position, from the current one
     */
    private function reorder(Advisor $advisor, Closure $target): void
    {
        DB::transaction(function () use ($advisor, $target): void {
            // The whole list is small: locking it keeps two moves from mixing.
            $ids = array_values(array_map('intval', Advisor::query()->inSiteOrder()->lockForUpdate()->pluck('id')->all()));
            $current = array_search($advisor->id, $ids, true);

            if ($current === false) {
                return;
            }

            array_splice($ids, $current, 1);
            array_splice($ids, max(0, min($target($current), count($ids))), 0, [$advisor->id]);

            foreach ($ids as $index => $id) {
                Advisor::query()->whereKey($id)->where('sort_order', '!=', $index + 1)->toBase()->update(['sort_order' => $index + 1]);
            }
        });
    }
}
