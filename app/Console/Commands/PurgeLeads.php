<?php

namespace App\Console\Commands;

use App\Models\Lead;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retention of visit requests: deletes, one by one and with their history,
 * the ones that have not moved for config('leads.retention_months').
 * Scheduled daily at 03:00 in Bogotá (routes/console.php); safe to run at
 * any time.
 */
#[Signature('leads:purge')]
#[Description('Delete the visit requests past their retention period')]
class PurgeLeads extends Command
{
    public function handle(): int
    {
        $deleted = 0;
        $cutoff = now()->subMonths(config()->integer('leads.retention_months'));

        Lead::query()
            ->where('last_activity_at', '<', $cutoff)
            ->select('id')
            ->lazyById(100)
            ->each(function (Lead $candidate) use ($cutoff, &$deleted): void {
                // Locked and checked again: a note or an assignment made
                // since the list was read keeps the request.
                $deleted += DB::transaction(function () use ($candidate, $cutoff): int {
                    $lead = Lead::query()->lockForUpdate()->whereKey($candidate->id)->where('last_activity_at', '<', $cutoff)->first();

                    return $lead?->delete() ? 1 : 0;
                });
            });

        $this->components->info(__('Visit requests deleted: :count.', ['count' => $deleted]));

        return self::SUCCESS;
    }
}
