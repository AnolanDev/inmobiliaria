<?php

namespace App\Actions\Site;

use App\Models\Project;
use App\Models\SiteFigure;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ColombianPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the site's texts and general contact: trade name, cover title (with
 * the part shown in the accent color) and subtitle, the featured project
 * of the home page cover (a published one; empty means the last
 * published), general WhatsApp, general email (internal) and up to four
 * trust figures, which replace the previous ones in the given order. Empty
 * means "use the neutral value".
 */
class SaveSiteSettings
{
    /**
     * @param  array{trade_name?: mixed, hero_title?: mixed, hero_highlight?: mixed, hero_subtitle?: mixed, featured_project_id?: mixed, whatsapp_number?: mixed, contact_email?: mixed, figures?: mixed}  $input
     *
     * @throws ValidationException
     */
    public function handle(User $by, array $input): void
    {
        $input = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $input);
        $input['figures'] = self::filledFigures($input['figures'] ?? []);

        $validator = Validator::make($input, [
            'trade_name' => ['nullable', 'string', 'max:120'],
            'hero_title' => ['nullable', 'string', 'max:120'],
            'hero_highlight' => ['nullable', 'string', 'max:60'],
            'hero_subtitle' => ['nullable', 'string', 'max:240'],
            'featured_project_id' => ['nullable', 'integer', 'min:1'],
            'whatsapp_number' => ['nullable', 'string', 'max:30', ColombianPhone::rule(mobileOnly: true)],
            'contact_email' => ['nullable', 'string', 'email', 'max:254'],
            'figures' => ['list', 'max:'.SiteFigure::MAX],
            'figures.*.value' => ['required', 'string', 'max:20'],
            'figures.*.label' => ['required', 'string', 'max:80'],
        ], [
            'figures.max' => __('Up to :max figures.', ['max' => SiteFigure::MAX]),
        ]);

        $validator->after(function ($validator) use ($input): void {
            $highlight = $input['hero_highlight'] ?? null;

            if (is_string($highlight) && ! str_contains((string) ($input['hero_title'] ?? ''), $highlight)) {
                $validator->errors()->add('hero_highlight', __('The highlighted part must appear exactly as written in the title.'));
            }

            $featured = $input['featured_project_id'] ?? null;

            if (! $validator->errors()->has('featured_project_id') && $featured !== null && ! Project::forPublicSite()->whereKey((int) $featured)->exists()) {
                $validator->errors()->add('featured_project_id', __('Choose a published project.'));
            }
        });

        /** @var array{trade_name: string|null, hero_title: string|null, hero_highlight: string|null, hero_subtitle: string|null, featured_project_id: int|string|null, whatsapp_number: string|null, contact_email: string|null, figures: list<array{value: string, label: string}>} $validated */
        $validated = $validator->validate();

        DB::transaction(function () use ($by, $validated): void {
            $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);

            $settings->forceFill([
                'trade_name' => $validated['trade_name'] ?? null,
                'hero_title' => $validated['hero_title'] ?? null,
                'hero_highlight' => $validated['hero_highlight'] ?? null,
                'hero_subtitle' => $validated['hero_subtitle'] ?? null,
                'featured_project_id' => ($validated['featured_project_id'] ?? null) === null ? null : (int) $validated['featured_project_id'],
                'whatsapp_number' => ($validated['whatsapp_number'] ?? null) === null ? null : ColombianPhone::normalize((string) $validated['whatsapp_number'], mobileOnly: true),
                'contact_email' => $validated['contact_email'] ?? null,
                'updated_by' => $by->id,
            ])->save();

            // Positions are unique: the figures are replaced as a whole.
            SiteFigure::query()->delete();

            foreach ($validated['figures'] as $position => $figure) {
                SiteFigure::query()->create(['value' => $figure['value'], 'label' => $figure['label'], 'sort_order' => $position + 1]);
            }
        });

        SiteSetting::forgetCurrent();
    }

    /**
     * The figures with something written, trimmed; rows left empty are dropped.
     *
     * @return mixed list of figures, or the input as it came when it is not a list
     */
    private static function filledFigures(mixed $figures): mixed
    {
        if (! is_array($figures)) {
            return $figures;
        }

        $filled = [];

        foreach ($figures as $figure) {
            $value = is_array($figure) && is_string($figure['value'] ?? null) ? trim($figure['value']) : '';
            $label = is_array($figure) && is_string($figure['label'] ?? null) ? trim($figure['label']) : '';

            if ($value !== '' || $label !== '') {
                $filled[] = ['value' => $value === '' ? null : $value, 'label' => $label === '' ? null : $label];
            }
        }

        return $filled;
    }
}
