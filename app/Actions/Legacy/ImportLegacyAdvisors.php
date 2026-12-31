<?php

namespace App\Actions\Legacy;

use App\Actions\Advisors\SetAdvisorPhoto;
use App\Enums\SocialNetwork;
use App\Models\Advisor;
use App\Support\ColombianPhone;
use App\Support\Legacy\LegacyFiles;
use App\Support\Legacy\LegacyImage;
use App\Support\Legacy\LegacyImportReport;
use App\Support\Legacy\LegacyPhotoPicker;
use App\Support\Legacy\LegacyText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;
use Throwable;

/**
 * Imports the previous website's active advisors (table "agents"). Every
 * one enters private and without a recorded authorization: being shown on
 * the previous website does not prove they authorized it under the current
 * policy (Ley 1581), so an administrator makes each one public once the
 * product owner has their signed authorization. They go to the end of the
 * manual order, in the previous order, without a featured slot and
 * without an account. Contact data that is not valid is dropped, and the
 * report says so without the data.
 */
class ImportLegacyAdvisors
{
    public const SECTION = 'advisors';

    /** Networks the previous website kept, as its column names. */
    private const NETWORKS = ['facebook', 'instagram', 'linkedin'];

    public function __construct(
        private SetAdvisorPhoto $setAdvisorPhoto,
        private LegacyPhotoPicker $photoPicker,
    ) {}

    /**
     * @return list<int> the legacy ids imported in this run (or that would be, in a dry run)
     */
    public function handle(LegacyFiles $files, LegacyImportReport $report, bool $dryRun): array
    {
        $imported = [];
        $agents = DB::connection('legacy')->table('agents')
            ->select(['id', 'name', 'email', 'phone', 'bio', 'facebook', 'instagram', 'linkedin', 'profile_picture', 'is_active', 'is_public'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($agents as $index => $agent) {
            if ($this->import($agent, $files, $report, $dryRun)) {
                $imported[] = (int) $agent->id;
            }

            $report->finish(self::SECTION, (int) $agent->id, $index + 1, $agents->count());
        }

        return $imported;
    }

    /**
     * @return bool whether it was imported (or would be, in a dry run)
     */
    private function import(stdClass $agent, LegacyFiles $files, LegacyImportReport $report, bool $dryRun): bool
    {
        $legacyId = (int) $agent->id;
        $name = trim((string) $agent->name);
        $note = fn (string $text) => $report->note(self::SECTION, $legacyId, $name, $text);

        if (! (bool) $agent->is_active) {
            $note(__('Inactive on the previous website: not imported.'));

            return false;
        }

        if (Advisor::query()->where('legacy_id', $legacyId)->exists()) {
            $note(__('Already imported: nothing changes.'));

            return false;
        }

        if ($name === '' || mb_strlen($name) > 150) {
            $note(__('Not imported: the name is empty or longer than 150 characters. Load the profile by hand.'));

            return false;
        }

        $attributes = $this->contactData($agent, $note);

        if (LegacyText::looksDamaged($name)) {
            $note(__('The name looks damaged (wrong characters): review it.'));
        }

        if (trim((string) $agent->bio) !== '') {
            $note(__('Had a biography: it is not imported.'));
        }

        if ((bool) $agent->is_public) {
            $note(__('Was visible on the previous website: it enters private. Collect the signed authorization before making it public.'));
        } else {
            $note(__('Enters private.'));
        }

        $photo = $this->photoPicker->candidates(LegacyImage::versions($agent->profile_picture), $files);

        if ($photo['problem'] !== null) {
            $note(__('Photo: :problem.', ['problem' => $photo['problem']]));
        }

        if ($photo['candidates'] !== [] && $photo['candidates'][0]['size'] !== LegacyImage::SIZES[0] && $photo['candidates'][0]['size'] !== LegacyImage::PLAIN) {
            $note(__('Photo: the ":size" version is used.', ['size' => $photo['candidates'][0]['size']]));
        }

        if ($dryRun) {
            $note(__('Imported, at the end of the order of the site.'));

            return true;
        }

        try {
            $this->create($legacyId, $name, $attributes, $photo['candidates'], $note);
            $note(__('Imported, at the end of the order of the site.'));

            return true;
        } catch (Throwable $exception) {
            $report->failure(self::SECTION, $legacyId, $name, __('Not imported, because of an error: :error', ['error' => LegacyImportReport::describe($exception)]));

            return false;
        }
    }

    /**
     * Valid email, phone (WhatsApp too when it is a mobile) and networks.
     *
     * @param  \Closure(string): void  $note
     * @return array{email: string|null, phone: string|null, whatsapp: string|null, social_links: array<string, string>|null}
     */
    private function contactData(stdClass $agent, \Closure $note): array
    {
        $email = trim((string) ($agent->email ?? ''));

        if ($email !== '' && Validator::make(['email' => $email], ['email' => ['email', 'max:255']])->fails()) {
            $note(__('The email is not valid: it is not imported.'));
            $email = '';
        }

        $rawPhone = trim((string) ($agent->phone ?? ''));
        $phone = $rawPhone === '' ? null : ColombianPhone::normalize($rawPhone);

        if ($rawPhone !== '' && $phone === null) {
            $note(__('The phone is not a valid Colombian number: it is not imported.'));
        }

        $links = [];

        foreach (self::NETWORKS as $column) {
            $url = trim((string) ($agent->{$column} ?? ''));
            $network = SocialNetwork::from($column);

            if ($url === '') {
                continue;
            }

            if ($network->accepts($url)) {
                $links[$network->value] = $url;
            } else {
                $note(__('The :network address is not valid: it is not imported.', ['network' => $network->label()]));
            }
        }

        return [
            'email' => $email === '' ? null : mb_strtolower($email),
            'phone' => $phone,
            'whatsapp' => $phone === null ? null : ColombianPhone::normalize($phone, mobileOnly: true),
            'social_links' => $links === [] ? null : $links,
        ];
    }

    /**
     * @param  array{email: string|null, phone: string|null, whatsapp: string|null, social_links: array<string, string>|null}  $attributes
     * @param  list<array{size: string, relative: string, path: string}>  $photos  largest first
     * @param  \Closure(string): void  $note
     */
    private function create(int $legacyId, string $name, array $attributes, array $photos, \Closure $note): void
    {
        $advisorId = null;

        try {
            DB::transaction(function () use ($legacyId, $name, $attributes, $photos, $note, &$advisorId): void {
                $advisor = new Advisor;
                $advisor->forceFill([
                    ...$attributes,
                    'name' => $name,
                    'is_public' => false,
                    'public_authorized_at' => null,
                    'sort_order' => (int) Advisor::query()->max('sort_order') + 1,
                    'legacy_id' => $legacyId,
                ])->save();
                $advisorId = $advisor->id;

                foreach ($photos as $photo) {
                    try {
                        $this->setAdvisorPhoto->handle($advisor, new UploadedFile($photo['path'], basename($photo['relative']), null, null, true));

                        return;
                    } catch (ValidationException $exception) {
                        $note(__('Photo ":path": :problem.', ['path' => $photo['relative'], 'problem' => $exception->validator->errors()->first()]));
                    }
                }
            });
        } catch (Throwable $exception) {
            // The advisor was rolled back: everything in its folder was written by this run.
            if ($advisorId !== null) {
                Storage::disk(config()->string('media.disk'))->deleteDirectory('advisors/'.$advisorId);
            }

            throw $exception;
        }
    }
}
