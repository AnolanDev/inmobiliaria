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
 * (config/legacy.php), and prints a report. Run once in the staging
 * subdomain (E8b), first with --dry-run; a second run duplicates nothing.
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
        $report = new LegacyImportReport;
        $advisors = $only === 'projects' ? [] : app(ImportLegacyAdvisors::class)->handle($files, $report, $dryRun);
        $projects = $only === 'advisors' ? [] : app(ImportLegacyProjects::class)->handle($files, $report, $dryRun);
        app(AssignLegacyAdvisors::class)->handle($projects, $advisors, $report, $dryRun);

        $this->components->info($dryRun
            ? __('Dry run: nothing was written. Advisors to import: :advisors. Projects to import: :projects.', ['advisors' => count($advisors), 'projects' => count($projects)])
            : __('Advisors imported: :advisors. Projects imported: :projects.', ['advisors' => count($advisors), 'projects' => count($projects)]));

        foreach ($report->lines([
            ImportLegacyAdvisors::SECTION => __('Advisors'),
            ImportLegacyProjects::SECTION => __('Projects'),
        ]) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
