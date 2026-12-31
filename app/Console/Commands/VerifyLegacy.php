<?php

namespace App\Console\Commands;

use App\Actions\Legacy\VerifyLegacyImport;
use App\Support\Legacy\LegacyImportReport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Checks, right after legacy:import (E8b), that every imported project,
 * advisor, photo, video and assignment comes from the same record of the
 * previous website. Only reads. The output can be pasted in a chat (see
 * App\Support\Legacy\LegacyVerification). Exit code: 0 without
 * differences, 1 with differences, 2 when it could not compare. Removed
 * with legacy:import, after E8c.
 */
#[Signature('legacy:verify')]
#[Description('Compare the imported advisors and projects with the previous website (read-only)')]
class VerifyLegacy extends Command
{
    public function handle(VerifyLegacyImport $verify): int
    {
        $database = config('database.connections.legacy.database');

        if (! is_string($database) || trim($database) === '') {
            $this->components->error(__('Set LEGACY_DB_DATABASE (with its read-only user) in the .env before verifying.'));

            return self::INVALID;
        }

        try {
            $result = $verify->handle();
        } catch (Throwable $exception) {
            // Only to the log: a database error names the database, its user and the values.
            report($exception);
            $this->components->error(__('The comparison could not be made (:error). The details are in the application log.', ['error' => LegacyImportReport::describe($exception)]));

            return self::INVALID;
        }

        $this->line(__('Only valid right after the import, before assigning advisors or editing anything in the panel: afterwards, every assignment made by hand and every edited name counts as a difference.'));
        $this->newLine();
        $this->line(__('Previous website and new site'));

        foreach ($result->summary() as $row) {
            $this->line('  '.__(':label: :previous → :current', $row));
        }

        $this->section(__('Notices (explained, not differences)'), $result->notices());
        $this->section(__('Differences'), $result->differences());

        $count = count($result->differences());
        $total = trans_choice('{1} One difference.|[0,*] :count differences.', $count);

        if ($count > 0) {
            $this->components->error($total);

            return self::FAILURE;
        }

        $this->components->info($total);

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $lines
     */
    private function section(string $title, array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $this->newLine();
        $this->line($title);

        foreach ($lines as $line) {
            $this->line('  · '.$line);
        }
    }
}
