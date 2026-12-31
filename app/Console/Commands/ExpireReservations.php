<?php

namespace App\Console\Commands;

use App\Actions\Reservations\ExpireOverdueReservations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Scheduled daily at 00:05 in Bogotá and every hour as a sweep (see
 * routes/console.php). Safe to run at any time and more than once.
 */
#[Signature('reservations:expire')]
#[Description('Mark as expired the active reservations whose deadline passed')]
class ExpireReservations extends Command
{
    public function handle(ExpireOverdueReservations $expireOverdueReservations): int
    {
        $result = $expireOverdueReservations->handle();

        $this->components->info(__('Reservations expired: :expired. Skipped because their unit was busy: :skipped.', $result));

        return self::SUCCESS;
    }
}
