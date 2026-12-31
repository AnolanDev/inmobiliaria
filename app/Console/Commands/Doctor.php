<?php

namespace App\Console\Commands;

use App\Enums\CheckStatus;
use App\Support\Doctor\Check;
use App\Support\Doctor\EnvironmentDoctor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks the hosting before and after each deployment (E8a), with the
 * console PHP: /opt/alt/php83/usr/bin/php artisan app:doctor. The output
 * can be pasted in a chat: it never shows the domain, paths of the account,
 * user names or secrets. Fails (exit code 1) when any check fails.
 */
#[Signature('app:doctor {--pre : Before activating a new version: also checks the deployment tools and skips what only exists after activation}')]
#[Description('Check the server, the configuration and the database of this installation')]
class Doctor extends Command
{
    public function handle(EnvironmentDoctor $doctor): int
    {
        $sections = $doctor->run(beforeActivation: (bool) $this->option('pre'));
        $counts = array_fill_keys(array_map(fn (CheckStatus $status): string => $status->value, CheckStatus::cases()), 0);

        foreach ($sections as $title => $checks) {
            $this->newLine();
            $this->line("<options=bold>{$title}</>");

            foreach ($checks as $check) {
                $counts[$check->status->value]++;
                $this->line('  '.$this->format($check));
            }
        }

        $this->newLine();
        $summary = __('Failed: :failed. Warnings: :warnings. Not checkable: :unknown.', [
            'failed' => $counts[CheckStatus::Failed->value],
            'warnings' => $counts[CheckStatus::Warning->value],
            'unknown' => $counts[CheckStatus::Unknown->value],
        ]);

        if ($counts[CheckStatus::Failed->value] > 0) {
            $this->components->error($summary);

            return self::FAILURE;
        }

        $this->components->info($summary);

        return self::SUCCESS;
    }

    private function format(Check $check): string
    {
        $color = match ($check->status) {
            CheckStatus::Ok => 'green',
            CheckStatus::Warning, CheckStatus::Unknown => 'yellow',
            CheckStatus::Failed => 'red',
            CheckStatus::Info => 'blue',
        };

        $line = "<fg={$color}>{$check->status->symbol()}</> {$check->label}";

        return $check->detail === null ? $line : "{$line}: {$check->detail}";
    }
}
