<?php

namespace App\Console\Commands;

use App\Actions\Legacy\AssignLegacyAdvisors;
use App\Actions\Legacy\ImportLegacyAdvisors;
use App\Actions\Legacy\ImportLegacyProjects;
use App\Support\Legacy\LegacyFiles;
use App\Support\Legacy\LegacyImportReport;
use App\Support\UploadLimit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Imports the previous website's advisors and projects (E7-2), reading its
 * database (the read-only "legacy" connection) and its files
 * (config/legacy.php), and prints each one as soon as it is done, with a
 * counter. Exit code 1 when something was not imported because of an
 * error. Run in the staging subdomain (E8b), first with --dry-run; running
 * it again duplicates nothing and imports the advisors, projects and
 * pending videos that are missing (AssignLegacyAdvisors says which pairs a
 * later run assigns).
 * Removed with the previous website, after E8c.
 */
#[Signature('legacy:import {--dry-run : Read and check everything, write nothing} {--only= : projects or advisors}')]
#[Description('Import the previous website\'s advisors and projects (read-only)')]
class ImportLegacy extends Command
{
    public function handle(): int
    {
        $only = $this->option('only');

        if ($only !== null && ! in_array($only, ['projects', 'advisors'], true)) {
            $this->components->error(__('--only accepts "projects" or "advisors".'));

            return self::INVALID;
        }

        $files = LegacyFiles::fromConfig();
        $database = config('database.connections.legacy.database');

        if ($files === null || ! is_string($database) || trim($database) === '') {
            $this->components->error(__('Set LEGACY_DB_DATABASE (with its read-only user) and LEGACY_STORAGE_PATH in the .env before importing.'));

            return self::FAILURE;
        }

        // A console run: PHP's limits for uploads over HTTP do not apply, only the product's (config/media.php).
        app()->instance(UploadLimit::class, new UploadLimit('0', '0'));

        $dryRun = (bool) $this->option('dry-run');
        $headings = [
            ImportLegacyAdvisors::SECTION => __('Advisors'),
            ImportLegacyProjects::SECTION => __('Projects'),
        ];
        $printed = null;
        $report = new LegacyImportReport(function (string $section, array $lines) use ($headings, &$printed): void {
            if ($section !== $printed) {
                $this->newLine();
                $this->line($headings[$section]);
                $printed = $section;
            }

            foreach ($lines as $line) {
                $this->line($line);
            }
        });
        $advisors = $only === 'projects' ? [] : app(ImportLegacyAdvisors::class)->handle($files, $report, $dryRun);
        $projects = $only === 'advisors' ? [] : app(ImportLegacyProjects::class)->handle($files, $report, $dryRun);
        app(AssignLegacyAdvisors::class)->handle($projects, $advisors, $report, $dryRun);

        // The advisors assigned to each project, known only once all of them are in.
        foreach ($report->lines($headings) as $line) {
            $this->line($line);
        }

        $this->components->info($dryRun
            ? __('Dry run: nothing was written. Advisors to import: :advisors. Projects to import: :projects.', ['advisors' => count($advisors), 'projects' => count($projects)])
            : __('Advisors imported: :advisors. Projects imported: :projects.', ['advisors' => count($advisors), 'projects' => count($projects)]));

        if ($report->failures() > 0) {
            $this->components->error(trans_choice('{1} One item was not imported because of an error: run legacy:import again.|[2,*] :count items were not imported because of an error: run legacy:import again.', $report->failures()));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
