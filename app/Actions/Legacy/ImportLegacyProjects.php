<?php

namespace App\Actions\Legacy;

use App\Actions\Projects\AddProjectPhoto;
use App\Actions\Projects\ProjectSlug;
use App\Actions\Projects\SetProjectVideoFile;
use App\Actions\Projects\SetProjectVideoLink;
use App\Enums\VideoSource;
use App\Enums\Zone;
use App\Models\Project;
use App\Support\FileType;
use App\Support\Legacy\LegacyFiles;
use App\Support\Legacy\LegacyImage;
use App\Support\Legacy\LegacyImportReport;
use App\Support\Legacy\LegacyPhotoPicker;
use App\Support\Legacy\LegacyPlaces;
use App\Support\Legacy\LegacyText;
use App\Support\UploadLimit;
use App\Support\VideoLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

/**
 * Imports the previous website's projects that were not deleted, as
 * drafts at the end of the manual order (in the previous order), without a
 * featured slot: the cover and the gallery through AddProjectPhoto, and one
 * video (the first YouTube or Vimeo link, or else the first .mp4). Prices,
 * units, financing and amenities are not imported: the report lists what
 * each project lacks before it can be published.
 *
 * A second run never changes a project already imported, except to take a
 * video that was too heavy the first time from the overrides folder.
 */
class ImportLegacyProjects
{
    public const SECTION = 'projects';

    /** The previous website's types, without accents or case. */
    private const ZONES = ['campestres' => Zone::Rural, 'urbanos' => Zone::Urban, 'turisticos' => Zone::Tourist];

    public function __construct(
        private ProjectSlug $projectSlug,
        private AddProjectPhoto $addProjectPhoto,
        private SetProjectVideoLink $setProjectVideoLink,
        private SetProjectVideoFile $setProjectVideoFile,
        private LegacyPhotoPicker $photoPicker,
        private LegacyPlaces $places,
        private UploadLimit $uploadLimit,
    ) {}

    /**
     * @return list<int> the legacy ids imported in this run (or that would be, in a dry run)
     */
    public function handle(LegacyFiles $files, LegacyImportReport $report, bool $dryRun): array
    {
        $imported = [];
        $propertyCounts = DB::connection('legacy')->table('properties')
            ->selectRaw('project_id, COUNT(*) AS total')
            ->whereNotNull('project_id')
            ->groupBy('project_id')
            ->pluck('total', 'project_id');
        $projects = DB::connection('legacy')->table('projects')
            ->select(['id', 'name', 'description', 'city', 'state', 'type', 'status', 'is_public', 'property_count', 'cover_image', 'gallery', 'videos'])
            ->whereNull('deleted_at')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($projects as $index => $row) {
            if ($this->import($row, $propertyCounts, $files, $report, $dryRun)) {
                $imported[] = (int) $row->id;
            }

            $report->finish(self::SECTION, (int) $row->id, $index + 1, $projects->count());
        }

        return $imported;
    }

    /**
     * @param  Collection<array-key, mixed>  $propertyCounts  legacy project id => properties
     * @return bool whether it was imported (or would be, in a dry run)
     */
    private function import(stdClass $row, Collection $propertyCounts, LegacyFiles $files, LegacyImportReport $report, bool $dryRun): bool
    {
        $legacyId = (int) $row->id;
        $name = trim((string) $row->name);
        $note = fn (string $text) => $report->note(self::SECTION, $legacyId, $name, $text);
        $failure = fn (string $text) => $report->failure(self::SECTION, $legacyId, $name, $text);
        $existing = Project::query()->where('legacy_id', $legacyId)->first();

        if ($existing !== null) {
            $note(__('Already imported: nothing changes.'));
            $this->completePendingVideo($existing, $row, $files, $note, $failure, $dryRun);

            return false;
        }

        if ($name === '' || mb_strlen($name) > 255) {
            $note(__('Not imported: the name is empty or longer than 255 characters.'));

            return false;
        }

        $this->describeState($row, $propertyCounts, $note);

        $zone = self::ZONES[Str::lower(Str::ascii(trim((string) $row->type)))] ?? null;

        if ($zone === null) {
            $note(__('Unknown type ":type": no zone.', ['type' => (string) $row->type]));
        }

        $municipalityId = $this->places->municipalityId($row->city, $row->state);

        if ($municipalityId === null) {
            $note(__('No municipality matches ":city, :state": choose it in the panel.', ['city' => (string) $row->city, 'state' => (string) $row->state]));
        }

        $description = LegacyText::plain($row->description);

        if ($description['converted']) {
            $note(__('The description had HTML: it was turned into text, one line per paragraph. Review it.'));
        }

        foreach ([$name, $description['text'], $row->city, $row->state] as $text) {
            if (LegacyText::looksDamaged($text)) {
                $note(__('Its name, description, city or department look damaged (wrong characters): review them.'));

                break;
            }
        }

        $photos = $this->photos($row, $files, $note);
        $video = $this->video($row, $files, $note);

        if ($dryRun) {
            $draft = (new Project)->forceFill(['zone' => $zone, 'municipality_id' => $municipalityId]);
            $this->noteMissing($photos === [] ? $draft->missingForPublication() : array_values(array_diff($draft->missingForPublication(), [__('Cover photo')])), $note);

            return true;
        }

        try {
            $project = $this->create($legacyId, $name, $zone, $municipalityId, $description['text'], $photos, $video, $note);
            $this->noteMissing($project->missingForPublication(), $note);

            return true;
        } catch (Throwable $exception) {
            $failure(__('Not imported, because of an error: :error', ['error' => LegacyImportReport::describe($exception)]));

            return false;
        }
    }

    /**
     * The same line in a dry run and in the real import.
     *
     * @param  list<string>  $missing
     * @param  \Closure(string): void  $note
     */
    private function noteMissing(array $missing, \Closure $note): void
    {
        $note($missing === []
            ? __('Imported as a draft.')
            : __('Imported as a draft. Missing before publishing: :missing.', ['missing' => implode(', ', $missing)]));
    }

    /**
     * Its status, visibility and number of properties on the previous website.
     *
     * @param  Collection<array-key, mixed>  $propertyCounts  legacy project id => properties
     * @param  \Closure(string): void  $note
     */
    private function describeState(stdClass $row, Collection $propertyCounts, \Closure $note): void
    {
        $status = (string) $row->status;

        if (Str::lower(Str::ascii($status)) === 'vendido') {
            $note(__('SOLD on the previous website: it enters as a draft.'));
        } elseif ($status !== '') {
            $note(__('Status on the previous website: :status.', ['status' => $status]));
        }

        $note((bool) $row->is_public ? __('Was public on the previous website.') : __('Was not public on the previous website.'));

        $counted = (int) ($propertyCounts[$row->id] ?? 0);
        $declared = $row->property_count === null ? null : (int) $row->property_count;
        $note($declared !== null && $declared !== $counted
            ? __('Properties on the previous website: :count (it said :declared). They are not imported: load the lots by CSV.', ['count' => $counted, 'declared' => $declared])
            : __('Properties on the previous website: :count. They are not imported: load the lots by CSV.', ['count' => $counted]));
    }

    /**
     * The cover first, then the gallery, each image once.
     *
     * @param  \Closure(string): void  $note
     * @return list<list<array{size: string, relative: string, path: string}>> per photo, its usable versions, largest first
     */
    private function photos(stdClass $row, LegacyFiles $files, \Closure $note): array
    {
        $images = [LegacyImage::versions($row->cover_image), ...LegacyImage::gallery($row->gallery)];
        $seen = [];
        $photos = [];
        $max = config()->integer('media.photos.max_per_project');

        foreach ($images as $versions) {
            if ($versions === []) {
                continue;
            }

            $key = LegacyFiles::relative($versions[0]['reference']) ?? $versions[0]['reference'];

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            if (count($photos) >= $max) {
                $note(__('Photo ":path": the project already has :max photos, the maximum.', ['path' => $key, 'max' => $max]));

                continue;
            }

            $picked = $this->photoPicker->candidates($versions, $files);

            if ($picked['candidates'] === []) {
                $note(__('Photo ":path": :problem.', ['path' => $key, 'problem' => $picked['problem'] ?? __('no version')]));

                continue;
            }

            if (! in_array($picked['candidates'][0]['size'], [LegacyImage::SIZES[0], LegacyImage::PLAIN], true)) {
                $note(__('Photo ":path": the ":size" version is used.', ['path' => $key, 'size' => $picked['candidates'][0]['size']]));
            }

            $photos[] = $picked['candidates'];
        }

        if ($photos === []) {
            $note(__('No photo: it needs a cover before publishing.'));
        }

        return $photos;
    }

    /**
     * The video to import: the first YouTube or Vimeo link or, without one,
     * the first .mp4 (from the overrides folder when it is there).
     *
     * @param  \Closure(string): void  $note
     * @return array{link: string}|array{relative: string, path: string, override: bool}|null
     */
    private function video(stdClass $row, LegacyFiles $files, \Closure $note): ?array
    {
        $videos = json_decode((string) $row->videos, true);
        $videos = is_array($videos) ? array_values(array_filter(array_map(
            fn (mixed $video): ?string => is_array($video) ? ($video['url'] ?? $video['path'] ?? null) : (is_string($video) ? trim($video) : null),
            $videos,
        ))) : [];

        if ($videos === []) {
            return null;
        }

        $link = collect($videos)->first(fn (string $video): bool => VideoLink::parse($video) !== null);
        $chosen = $link ?? collect($videos)->first(fn (string $video): bool => str_ends_with(Str::lower((string) LegacyFiles::relative($video)), '.mp4'));

        foreach ($videos as $video) {
            if ($video !== $chosen) {
                $note(__('Video ":video": only one video per project; not imported.', ['video' => LegacyFiles::relative($video) ?? $video]));
            }
        }

        if ($chosen === null) {
            return null;
        }

        if ($link !== null) {
            $note(__('Video: the YouTube or Vimeo link.'));

            return ['link' => $link];
        }

        return $this->videoFile((string) LegacyFiles::relative($chosen), $files, $note);
    }

    /**
     * @param  \Closure(string): void  $note
     * @return array{relative: string, path: string, override: bool}|null null when it cannot be imported now
     */
    private function videoFile(string $relative, LegacyFiles $files, \Closure $note): ?array
    {
        $found = $files->findVideo($relative);

        if ($found === null) {
            $note(__('Video ":path": it does not exist.', ['path' => $relative]));

            return null;
        }

        $maxKilobytes = $this->uploadLimit->kilobytes(config()->integer('media.video.max_kilobytes'));
        $kilobytes = (int) ceil(((int) filesize($found['path'])) / 1024);

        if ($kilobytes > $maxKilobytes) {
            $note(__('Video ":path" weighs :size, more than :max: not imported. Compress it and leave it in the overrides folder with the same path; the next run takes it.', [
                'path' => $relative,
                'size' => UploadLimit::label($kilobytes),
                'max' => UploadLimit::label($maxKilobytes),
            ]));

            return null;
        }

        if (FileType::detect($found['path']) !== 'video/mp4') {
            $note(__('Video ":path": it is not a real .mp4.', ['path' => $relative]));

            return null;
        }

        $note($found['override']
            ? __('Video ":path" (:size), from the overrides folder.', ['path' => $relative, 'size' => UploadLimit::label($kilobytes)])
            : __('Video ":path" (:size).', ['path' => $relative, 'size' => UploadLimit::label($kilobytes)]));

        return ['relative' => $relative, 'path' => $found['path'], 'override' => $found['override']];
    }

    /**
     * A project imported earlier without video, whose .mp4 was too heavy
     * then: its compressed copy from the overrides folder. A video removed
     * after the import (legacy_video_path is kept) never comes back.
     *
     * @param  \Closure(string): void  $note
     * @param  \Closure(string): void  $failure
     */
    private function completePendingVideo(Project $project, stdClass $row, LegacyFiles $files, \Closure $note, \Closure $failure, bool $dryRun): void
    {
        if ($project->video_source !== VideoSource::None || $project->legacy_video_path !== null) {
            return;
        }

        $video = $this->video($row, $files, fn (string $text) => null);

        // Only the compressed copy: a video that was missing or not a real .mp4 the first time stays out.
        if ($video === null || isset($video['link']) || ! $video['override']) {
            return;
        }

        if ($dryRun) {
            $note(__('Its pending video would be imported: ":path".', ['path' => $video['relative']]));

            return;
        }

        $disk = Storage::disk(config()->string('media.disk'));
        $directory = 'projects/'.$project->id.'/video';
        $before = $disk->allFiles($directory);

        try {
            DB::transaction(fn () => $this->attachVideoFile($project, $video));
            $note(__('Its pending video was imported: ":path".', ['path' => $video['relative']]));
        } catch (Throwable $exception) {
            $project->refresh();
            $disk->delete(array_values(array_diff($disk->allFiles($directory), $before)));
            $failure(__('Its pending video could not be imported: :error', ['error' => LegacyImportReport::describe($exception)]));
        }
    }

    /**
     * @param  list<list<array{size: string, relative: string, path: string}>>  $photos
     * @param  array{link: string}|array{relative: string, path: string, override: bool}|null  $video
     * @param  \Closure(string): void  $note
     */
    private function create(int $legacyId, string $name, ?Zone $zone, ?int $municipalityId, ?string $description, array $photos, ?array $video, \Closure $note): Project
    {
        $projectId = null;

        try {
            return DB::transaction(function () use ($legacyId, $name, $zone, $municipalityId, $description, $photos, $video, $note, &$projectId): Project {
                $project = new Project;
                $project->forceFill([
                    'name' => $name,
                    'slug' => $this->projectSlug->for($name),
                    'zone' => $zone,
                    'municipality_id' => $municipalityId,
                    'description' => $description,
                    'sort_order' => (int) Project::query()->max('sort_order') + 1,
                    'legacy_id' => $legacyId,
                ])->save();
                $projectId = $project->id;

                foreach ($photos as $versions) {
                    foreach ($versions as $version) {
                        try {
                            $photo = $this->addProjectPhoto->handle($project, new UploadedFile($version['path'], basename($version['relative']), null, null, true));
                            $photo->forceFill(['legacy_path' => $version['relative']])->save();

                            continue 2;
                        } catch (ValidationException $exception) {
                            $note(__('Photo ":path": :problem.', ['path' => $version['relative'], 'problem' => $exception->validator->errors()->first()]));
                        }
                    }
                }

                if ($video !== null && isset($video['link'])) {
                    $this->setProjectVideoLink->handle($project, $video['link']);
                } elseif ($video !== null) {
                    $this->attachVideoFile($project, $video);
                }

                return $project;
            });
        } catch (Throwable $exception) {
            // The project was rolled back: everything in its folder was written by this run.
            if ($projectId !== null) {
                Storage::disk(config()->string('media.disk'))->deleteDirectory('projects/'.$projectId);
            }

            throw $exception;
        }
    }

    /**
     * @param  array{relative: string, path: string, override: bool}  $video
     */
    private function attachVideoFile(Project $project, array $video): void
    {
        $this->setProjectVideoFile->handle($project, new UploadedFile($video['path'], basename($video['relative']), null, null, true));
        $project->forceFill(['legacy_video_path' => $video['relative']])->save();
    }
}
