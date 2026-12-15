<?php

namespace App\Actions\Legacy;

use App\Models\Advisor;
use App\Models\Project;
use App\Support\Legacy\LegacyImportReport;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Which advisors attend each imported project: the previous website had no
 * such list, so it comes from its properties (an advisor with at least one
 * property in the project), in the order of each advisor's sort_order.
 * Only pairs whose project or advisor entered in this run, after the
 * advisors the project already had: a second run changes nothing, and two
 * runs with --only still assign.
 */
class AssignLegacyAdvisors
{
    /**
     * @param  list<int>  $newProjects  legacy ids of the projects imported in this run
     * @param  list<int>  $newAdvisors  legacy ids of the advisors imported in this run
     */
    public function handle(array $newProjects, array $newAdvisors, LegacyImportReport $report, bool $dryRun): void
    {
        $pairs = DB::connection('legacy')->table('properties')
            ->select(['project_id', 'agent_id'])
            ->whereNotNull('project_id')
            ->whereNotNull('agent_id')
            ->distinct()
            ->get();

        $projectIds = $pairs->pluck('project_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $agentIds = $pairs->pluck('agent_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all();

        // What exists after this run: already imported, or imported now (in a dry run, would be).
        $projects = Project::query()->whereIn('legacy_id', $projectIds)->pluck('id', 'legacy_id')->all();
        $advisors = Advisor::query()->whereIn('legacy_id', $agentIds)->pluck('id', 'legacy_id')->all();
        $legacyProjects = DB::connection('legacy')->table('projects')->whereIn('id', $projectIds)->whereNull('deleted_at')->pluck('name', 'id');
        $agents = DB::connection('legacy')->table('agents')
            ->whereIn('id', $agentIds)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name']);

        foreach ($legacyProjects as $legacyProjectId => $projectName) {
            $legacyProjectId = (int) $legacyProjectId;
            $projectExists = isset($projects[$legacyProjectId]) || in_array($legacyProjectId, $newProjects, true);

            if (! $projectExists) {
                continue;
            }

            $attending = $pairs->where('project_id', $legacyProjectId)->pluck('agent_id')->map(fn (mixed $id): int => (int) $id)->all();
            $chosen = $agents->filter(fn (stdClass $agent): bool => in_array((int) $agent->id, $attending, true)
                && (isset($advisors[(int) $agent->id]) || in_array((int) $agent->id, $newAdvisors, true))
                && (in_array($legacyProjectId, $newProjects, true) || in_array((int) $agent->id, $newAdvisors, true)))
                ->values();

            if ($chosen->isEmpty()) {
                continue;
            }

            $report->note(ImportLegacyProjects::SECTION, $legacyProjectId, (string) $projectName, __('Advisors (from its properties): :names.', [
                'names' => $chosen->pluck('name')->implode(', '),
            ]));

            if ($dryRun) {
                continue;
            }

            $project = Project::query()->where('legacy_id', $legacyProjectId)->firstOrFail();
            $position = (int) DB::table('advisor_project')->where('project_id', $project->id)->max('sort_order');
            $attach = [];

            foreach ($chosen as $agent) {
                $advisorId = (int) Advisor::query()->where('legacy_id', (int) $agent->id)->value('id');

                if (! $project->advisors()->whereKey($advisorId)->exists()) {
                    $attach[$advisorId] = ['sort_order' => ++$position];
                }
            }

            $project->advisors()->attach($attach);
        }
    }
}
