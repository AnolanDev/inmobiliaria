<?php

namespace App\Actions\Legacy;

use App\Enums\VideoSource;
use App\Models\Advisor;
use App\Models\Project;
use App\Support\Legacy\LegacyFiles;
use App\Support\Legacy\LegacyImage;
use App\Support\Legacy\LegacyVerification;
use App\Support\VideoLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Compares what legacy:import wrote with the previous website's database,
 * always by legacy_id, never by name or position. Only reads, in both
 * databases, and never opens a file. It keeps its own reading of the
 * previous data (apart from how an image or a path is read), so a mistake
 * of the importer is not repeated here.
 *
 * Meant for right after the import: a name or a video changed later in the
 * panel is also a difference.
 */
class VerifyLegacyImport
{
    public function handle(): LegacyVerification
    {
        $result = new LegacyVerification;

        $legacyProjects = DB::connection('legacy')->table('projects')
            ->select(['id', 'name', 'cover_image', 'gallery', 'videos', 'deleted_at'])
            ->orderBy('id')
            ->get()
            ->keyBy(fn (stdClass $row): int => (int) $row->id);
        $agents = DB::connection('legacy')->table('agents')
            ->select(['id', 'name', 'is_active'])
            ->orderBy('id')
            ->get()
            ->keyBy(fn (stdClass $row): int => (int) $row->id);

        $projects = Project::query()->whereNotNull('legacy_id')->orderBy('legacy_id')->get()
            ->keyBy(fn (Project $project): int => (int) $project->legacy_id);
        $advisors = Advisor::query()->whereNotNull('legacy_id')->orderBy('legacy_id')->get(['id', 'legacy_id', 'name'])
            ->keyBy(fn (Advisor $advisor): int => (int) $advisor->legacy_id);

        $this->projects($legacyProjects, $projects, $result);
        $this->advisors($agents, $advisors, $result);
        $this->photos($legacyProjects, $projects, $result);
        $this->videos($legacyProjects, $projects, $result);
        $this->assignments($legacyProjects, $agents, $projects, $advisors, $result);

        return $result;
    }

    /**
     * @param  Collection<int, stdClass>  $legacyProjects
     * @param  Collection<int, Project>  $projects
     */
    private function projects(Collection $legacyProjects, Collection $projects, LegacyVerification $result): void
    {
        foreach ($projects as $legacyId => $project) {
            $row = $legacyProjects->get($legacyId);

            if ($row === null) {
                $result->difference(__('Project no. :project: it does not exist on the previous website.', ['project' => $legacyId]));
            } elseif ($row->deleted_at !== null) {
                $result->difference(__('Project no. :project: imported, but deleted on the previous website.', ['project' => $legacyId]));
            } elseif (trim((string) $row->name) !== trim($project->name)) {
                $result->difference(__('Project no. :project: its name is not the one of the previous website.', ['project' => $legacyId]));
            }
        }

        $live = $legacyProjects->filter(fn (stdClass $row): bool => $row->deleted_at === null);

        foreach ($live->diffKeys($projects) as $legacyId => $row) {
            if ($this->nameFits((string) $row->name, 255)) {
                $result->difference(__('Project no. :project: it was not imported.', ['project' => $legacyId]));
            } else {
                $result->notice(__('Project no. :project: not imported, its name is empty or too long.', ['project' => $legacyId]));
            }
        }

        $result->count(__('Projects'), $live->count(), $projects->count());
    }

    /**
     * @param  Collection<int, stdClass>  $agents
     * @param  Collection<int, Advisor>  $advisors
     */
    private function advisors(Collection $agents, Collection $advisors, LegacyVerification $result): void
    {
        foreach ($advisors as $legacyId => $advisor) {
            $row = $agents->get($legacyId);

            if ($row === null) {
                $result->difference(__('Advisor no. :advisor: does not exist on the previous website.', ['advisor' => $legacyId]));
            } elseif (! (bool) $row->is_active) {
                $result->difference(__('Advisor no. :advisor: imported, but inactive on the previous website.', ['advisor' => $legacyId]));
            } elseif (trim((string) $row->name) !== trim($advisor->name)) {
                $result->difference(__('Advisor no. :advisor: the name is not the one of the previous website.', ['advisor' => $legacyId]));
            }
        }

        $active = $agents->filter(fn (stdClass $row): bool => (bool) $row->is_active);

        foreach ($active->diffKeys($advisors) as $legacyId => $row) {
            if ($this->nameFits((string) $row->name, 150)) {
                $result->difference(__('Advisor no. :advisor: was not imported.', ['advisor' => $legacyId]));
            } else {
                $result->notice(__('Advisor no. :advisor: not imported, the name is empty or too long.', ['advisor' => $legacyId]));
            }
        }

        $result->count(__('Active advisors'), $active->count(), $advisors->count());
    }

    /**
     * Every imported photo belongs to the cover or the gallery of its own
     * project, in any of the sizes the importer may have taken.
     *
     * @param  Collection<int, stdClass>  $legacyProjects
     * @param  Collection<int, Project>  $projects
     */
    private function photos(Collection $legacyProjects, Collection $projects, LegacyVerification $result): void
    {
        $owners = [];
        $images = [];

        foreach ($legacyProjects as $legacyId => $row) {
            $images[$legacyId] = [];

            foreach ([LegacyImage::versions($row->cover_image), ...LegacyImage::gallery($row->gallery)] as $versions) {
                if ($versions === []) {
                    continue;
                }

                // An image is counted once, also when the cover is in the gallery.
                $image = LegacyFiles::relative($versions[0]['reference']) ?? $versions[0]['reference'];
                $images[$legacyId][$image] = true;

                foreach ($versions as $version) {
                    $path = LegacyFiles::relative($version['reference']);

                    if ($path !== null) {
                        $owners[$path][$legacyId] ??= $image;
                    }
                }
            }
        }

        $photos = DB::table('project_media')
            ->join('projects', 'projects.id', '=', 'project_media.project_id')
            ->whereNotNull('project_media.legacy_path')
            ->orderBy('project_media.id')
            ->get(['project_media.id', 'project_media.legacy_path', 'projects.legacy_id']);

        $seen = [];

        foreach ($photos as $photo) {
            if ($photo->legacy_id === null) {
                $result->difference(__('Photo with id :photo: it comes from the previous website, but its project was not imported from there.', ['photo' => $photo->id]));

                continue;
            }

            $found = array_keys($owners[(string) $photo->legacy_path] ?? []);

            if (in_array((int) $photo->legacy_id, $found, true)) {
                $image = $owners[(string) $photo->legacy_path][(int) $photo->legacy_id];

                if (isset($seen[(int) $photo->legacy_id][$image])) {
                    $result->difference(__('Project no. :project: the photo with id :photo is repeated.', ['project' => $photo->legacy_id, 'photo' => $photo->id]));
                }

                $seen[(int) $photo->legacy_id][$image] = true;

                continue;
            }

            $result->difference($found === []
                ? __('Project no. :project: the photo with id :photo is not in any project of the previous website.', ['project' => $photo->legacy_id, 'photo' => $photo->id])
                : __('Project no. :project: the photo with id :photo belongs to project no. :others.', ['project' => $photo->legacy_id, 'photo' => $photo->id, 'others' => implode(', ', $found)]));
        }

        $imported = $photos->countBy(fn (stdClass $photo): string => (string) $photo->legacy_id);
        $total = 0;

        foreach ($legacyProjects as $legacyId => $row) {
            if ($row->deleted_at !== null) {
                continue;
            }

            $expected = count($images[$legacyId]);
            $current = (int) $imported->get((string) $legacyId, 0);
            $total += $expected;

            if ($projects->has($legacyId) && $current < $expected) {
                $result->notice(__('Project no. :project: :current of its :expected photos. The report of the import says why.', ['project' => $legacyId, 'current' => $current, 'expected' => $expected]));
            }
        }

        $result->count(__('Photos'), $total, $photos->count());
    }

    /**
     * @param  Collection<int, stdClass>  $legacyProjects
     * @param  Collection<int, Project>  $projects
     */
    private function videos(Collection $legacyProjects, Collection $projects, LegacyVerification $result): void
    {
        $withVideo = 0;

        foreach ($legacyProjects as $legacyId => $row) {
            if ($row->deleted_at === null && $this->videoReferences($row->videos) !== []) {
                $withVideo++;

                if ($projects->get($legacyId)?->video_source === VideoSource::None) {
                    $result->notice(__('Project no. :project: it had a video and has none now. The report of the import says why.', ['project' => $legacyId]));
                }
            }
        }

        foreach ($projects as $legacyId => $project) {
            $references = $this->videoReferences($legacyProjects->get($legacyId)?->videos);
            $path = $project->legacy_video_path;

            if ($path !== null && ! in_array($path, array_map(LegacyFiles::relative(...), $references), true)) {
                $result->difference(__('Project no. :project: its video file is not one of its videos on the previous website.', ['project' => $legacyId]));
            }

            $link = $project->videoLink();

            if ($link !== null && ! in_array($link->watchUrl(), array_map(fn (string $url): ?string => VideoLink::parse($url)?->watchUrl(), $references), true)) {
                $result->difference(__('Project no. :project: its video link is not one of its videos on the previous website.', ['project' => $legacyId]));
            }
        }

        $result->count(__('Projects with video'), $withVideo, $projects->filter(fn (Project $project): bool => $project->video_source !== VideoSource::None)->count());
    }

    /**
     * Every assignment comes from a property of that project and advisor,
     * and every such pair was assigned or has a reason not to be.
     *
     * @param  Collection<int, stdClass>  $legacyProjects
     * @param  Collection<int, stdClass>  $agents
     * @param  Collection<int, Project>  $projects
     * @param  Collection<int, Advisor>  $advisors
     */
    private function assignments(Collection $legacyProjects, Collection $agents, Collection $projects, Collection $advisors, LegacyVerification $result): void
    {
        $key = fn (stdClass $pair): string => $pair->project_id.':'.$pair->agent_id;
        $pairs = DB::connection('legacy')->table('properties')
            ->select(['project_id', 'agent_id'])
            ->whereNotNull('project_id')
            ->whereNotNull('agent_id')
            ->distinct()
            ->orderBy('project_id')
            ->orderBy('agent_id')
            ->get()
            ->keyBy($key);

        // Only between imported ones: an advisor added in the panel has nothing to compare with.
        $assigned = DB::table('advisor_project')
            ->join('projects', 'projects.id', '=', 'advisor_project.project_id')
            ->join('advisors', 'advisors.id', '=', 'advisor_project.advisor_id')
            ->whereNotNull('projects.legacy_id')
            ->whereNotNull('advisors.legacy_id')
            ->orderBy('projects.legacy_id')
            ->orderBy('advisors.legacy_id')
            ->get(['projects.legacy_id AS project_id', 'advisors.legacy_id AS agent_id'])
            ->keyBy($key);

        foreach ($assigned->diffKeys($pairs) as $pair) {
            $result->difference(__('Project no. :project and advisor no. :advisor: assigned, but without any property in common on the previous website.', [
                'project' => $pair->project_id,
                'advisor' => $pair->agent_id,
            ]));
        }

        foreach ($pairs->diffKeys($assigned) as $pair) {
            $reason = $this->unassignedReason(
                $legacyProjects->get((int) $pair->project_id),
                $agents->get((int) $pair->agent_id),
                $projects->has((int) $pair->project_id),
                $advisors->has((int) $pair->agent_id),
            );

            if ($reason === null) {
                $result->difference(__('Project no. :project and advisor no. :advisor: both were imported, but they are not assigned.', [
                    'project' => $pair->project_id,
                    'advisor' => $pair->agent_id,
                ]));
            } else {
                $result->notice(__('Project no. :project and advisor no. :advisor: not assigned, :reason.', [
                    'project' => $pair->project_id,
                    'advisor' => $pair->agent_id,
                    'reason' => $reason,
                ]));
            }
        }

        $byHand = DB::table('advisor_project')
            ->join('projects', 'projects.id', '=', 'advisor_project.project_id')
            ->join('advisors', 'advisors.id', '=', 'advisor_project.advisor_id')
            ->whereRaw('(projects.legacy_id IS NULL) <> (advisors.legacy_id IS NULL)')
            ->count();

        if ($byHand > 0) {
            $result->notice(__('Assignments not compared, because the project or the advisor was created in the panel: :count.', ['count' => $byHand]));
        }

        $result->count(__('Assignments'), $pairs->count(), $assigned->count());
    }

    /**
     * Why the importer did not assign a pair, or null when it should have.
     */
    private function unassignedReason(?stdClass $legacyProject, ?stdClass $agent, bool $projectImported, bool $advisorImported): ?string
    {
        if ($legacyProject === null) {
            return __('the project does not exist on the previous website');
        }

        if ($legacyProject->deleted_at !== null) {
            return __('the project was deleted on the previous website');
        }

        if ($agent === null) {
            return __('the advisor does not exist on the previous website');
        }

        if (! (bool) $agent->is_active) {
            return __('the advisor was inactive on the previous website');
        }

        if (! $projectImported) {
            return __('the project was not imported');
        }

        if (! $advisorImported) {
            return __('the advisor was not imported');
        }

        return null;
    }

    /**
     * The importer leaves out an empty name or one longer than its column.
     */
    private function nameFits(string $name, int $max): bool
    {
        return trim($name) !== '' && mb_strlen(trim($name)) <= $max;
    }

    /**
     * The "videos" of a project: paths or links, plain or inside an object.
     *
     * @return list<string>
     */
    private function videoReferences(mixed $value): array
    {
        $videos = is_string($value) ? json_decode($value, true) : null;
        $references = [];

        foreach (is_array($videos) ? $videos : [] as $video) {
            $reference = is_array($video) ? ($video['url'] ?? $video['path'] ?? null) : $video;

            if (is_string($reference) && trim($reference) !== '') {
                $references[] = trim($reference);
            }
        }

        return $references;
    }
}
