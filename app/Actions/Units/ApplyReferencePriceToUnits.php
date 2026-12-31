<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\UnitPriceChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Apply the new value to the available units" (administrators only).
 * Changing the project's reference value never reprices units by itself;
 * this action does, explicitly, for the units that follow the reference:
 * available, without a custom value, and whose value differs from it. Each
 * new price goes to the price history.
 *
 * Units with a current reservation are left out as well: their reservation
 * keeps its agreed price anyway, but their list price stays as it was.
 */
class ApplyReferencePriceToUnits
{
    public function __construct(private UnitHistory $history) {}

    /**
     * What the action would change, without changing anything.
     *
     * @return array{count: int, total_before: int, total_after: int, sample: list<array{code: string, before: int, after: int}>}
     */
    public function preview(Project $project, int $sampleSize = 10): array
    {
        $reference = $project->reference_price_per_m2;

        if ($reference === null) {
            return ['count' => 0, 'total_before' => 0, 'total_after' => 0, 'sample' => []];
        }

        $units = $this->affected($project->units(), $reference)->orderBy('code')->get();
        $totalAfter = 0;
        $sample = [];

        foreach ($units as $unit) {
            $after = $this->newPrice($unit, $reference);
            $totalAfter += $after;

            if (count($sample) < $sampleSize) {
                $sample[] = ['code' => $unit->code, 'before' => $unit->price, 'after' => $after];
            }
        }

        return [
            'count' => $units->count(),
            'total_before' => (int) $units->sum('price'),
            'total_after' => $totalAfter,
            'sample' => $sample,
        ];
    }

    /**
     * @param  int  $expectedReference  the reference value the person saw in the preview
     * @return int how many units changed
     *
     * @throws ValidationException when the project has no reference value, or it changed since the preview
     */
    public function handle(Project $project, int $expectedReference, User $actor): int
    {
        return DB::transaction(function () use ($project, $expectedReference, $actor): int {
            // Project first, then units in id order: the same order everywhere avoids deadlocks.
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $reference = $locked->reference_price_per_m2
                ?? throw ValidationException::withMessages(['project' => __('The project has no reference value per m².')]);

            if ($reference !== $expectedReference) {
                throw ValidationException::withMessages(['project' => __('The reference value changed in the meantime. Review the preview again.')]);
            }

            /** @var Collection<int, Unit> $units */
            // Units first (locking read, without the reservations subquery:
            // a plain read inside it would fix the snapshot before the locks
            // are held), then their current reservations with a plain read.
            // Every write to a unit's reservations locks the unit first, so
            // that read sees the latest ones and takes no gap locks.
            $units = $this->candidates($locked->units(), $reference)->orderBy('id')->lockForUpdate()->get();
            $reserved = Reservation::query()
                ->current()
                ->whereIn('unit_id', $units->modelKeys())
                ->pluck('unit_id')
                ->all();
            $units = $units->reject(fn (Unit $unit): bool => in_array($unit->id, $reserved, true))->values();
            // The reference is an internal rule: the note, seen by every role, does not carry it.
            $note = __('New general value per m² applied');

            foreach ($units as $unit) {
                $price = UnitInput::price($unit->areaHundredths(), $reference);

                if ($price['error'] !== null) {
                    throw ValidationException::withMessages(['project' => __('Unit :code: :error', ['code' => $unit->code, 'error' => $price['error']])]);
                }

                $before = UnitHistory::pricing($unit);
                $unit->forceFill([
                    'price_per_m2' => $reference,
                    'price' => $price['value'],
                ])->save();

                $this->history->price($unit, UnitPriceChange::SOURCE_REFERENCE_UPDATE, $before, $note, $actor);
            }

            return $units->count();
        });
    }

    /**
     * @param  HasMany<Unit, Project>  $units
     * @return HasMany<Unit, Project>
     */
    private function affected(HasMany $units, int $reference): HasMany
    {
        return $this->candidates($units, $reference)->whereDoesntHave('currentReservation');
    }

    /**
     * The units that follow the reference, before looking at reservations.
     *
     * @param  HasMany<Unit, Project>  $units
     * @return HasMany<Unit, Project>
     */
    private function candidates(HasMany $units, int $reference): HasMany
    {
        return $units
            ->where('status', UnitStatus::Available)
            ->where('price_per_m2_is_custom', false)
            ->where('price_per_m2', '<>', $reference);
    }

    /**
     * For the preview: 0 when the price would round to $ 0 (handle() refuses it).
     */
    private function newPrice(Unit $unit, int $reference): int
    {
        return UnitInput::price($unit->areaHundredths(), $reference)['value'] ?? 0;
    }
}
