<?php

namespace App\Actions\Site;

use App\Enums\SocialNetwork;
use App\Models\SiteFigure;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\ColombianPhone;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Saves the site's texts and general contact: trade name, cover title (with
 * the part shown in the accent color) and subtitle, general WhatsApp,
 * the email for notices (internal), the public contact details (phone,
 * mobile or landline; email, in lowercase; office address, one line; and
 * opening hours, with their line breaks), the company's social networks
 * (each one an https address of that network) and up to four trust
 * figures, which replace the previous ones in the given order. Empty means
 * "use the neutral value" (for a network: no icon; for a contact detail:
 * not shown).
 */
class SaveSiteSettings
{
    /**
     * @param  array{trade_name?: mixed, hero_title?: mixed, hero_highlight?: mixed, hero_subtitle?: mixed, whatsapp_number?: mixed, public_phone?: mixed, public_email?: mixed, office_address?: mixed, opening_hours?: mixed, contact_email?: mixed, facebook_url?: mixed, instagram_url?: mixed, tiktok_url?: mixed, linkedin_url?: mixed, figures?: mixed}  $input
     *
     * @throws ValidationException
     */
    public function handle(User $by, array $input): void
    {
        // One kind of line break, so the opening hours count and show the same everywhere.
        $input = array_map(fn (mixed $value): mixed => is_string($value) ? str_replace("\r\n", "\n", $value) : $value, $input);
        $input = array_map(fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value), $input);
        $input['figures'] = self::filledFigures($input['figures'] ?? []);

        $rules = [];

        foreach (SiteSetting::SOCIAL_COLUMNS as $network => $column) {
            $rules[$column] = ['nullable', 'string', 'max:255', self::socialLinkRule(SocialNetwork::from($network))];
        }

        $validator = Validator::make($input, $rules + [
            'trade_name' => ['nullable', 'string', 'max:120'],
            'hero_title' => ['nullable', 'string', 'max:120'],
            'hero_highlight' => ['nullable', 'string', 'max:60'],
            'hero_subtitle' => ['nullable', 'string', 'max:240'],
            'whatsapp_number' => ['nullable', 'string', 'max:30', ColombianPhone::rule(mobileOnly: true)],
            'public_phone' => ['nullable', 'string', 'max:30', ColombianPhone::rule(mobileOnly: false)],
            'public_email' => ['nullable', 'string', 'email', 'max:254'],
            'office_address' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'opening_hours' => ['nullable', 'string', 'max:200'],
            'contact_email' => ['nullable', 'string', 'email', 'max:254'],
            'figures' => ['list', 'max:'.SiteFigure::MAX],
            'figures.*.value' => ['required', 'string', 'max:20'],
            'figures.*.label' => ['required', 'string', 'max:80'],
        ], [
            'figures.max' => __('Up to :max figures.', ['max' => SiteFigure::MAX]),
            'office_address.not_regex' => __('Write the address in a single line.'),
        ]);

        $validator->after(function ($validator) use ($input): void {
            $highlight = $input['hero_highlight'] ?? null;

            if (is_string($highlight) && ! str_contains((string) ($input['hero_title'] ?? ''), $highlight)) {
                $validator->errors()->add('hero_highlight', __('The highlighted part must appear exactly as written in the title.'));
            }
        });

        /** @var array{trade_name: string|null, hero_title: string|null, hero_highlight: string|null, hero_subtitle: string|null, whatsapp_number: string|null, public_phone?: string|null, public_email?: string|null, office_address?: string|null, opening_hours?: string|null, contact_email: string|null, facebook_url?: string|null, instagram_url?: string|null, tiktok_url?: string|null, linkedin_url?: string|null, figures: list<array{value: string, label: string}>} $validated */
        $validated = $validator->validate();

        DB::transaction(function () use ($by, $validated): void {
            $settings = SiteSetting::query()->lockForUpdate()->findOrFail(SiteSetting::ID);

            $settings->forceFill([
                'trade_name' => $validated['trade_name'] ?? null,
                'hero_title' => $validated['hero_title'] ?? null,
                'hero_highlight' => $validated['hero_highlight'] ?? null,
                'hero_subtitle' => $validated['hero_subtitle'] ?? null,
                'whatsapp_number' => ($validated['whatsapp_number'] ?? null) === null ? null : ColombianPhone::normalize((string) $validated['whatsapp_number'], mobileOnly: true),
                'public_phone' => ($validated['public_phone'] ?? null) === null ? null : ColombianPhone::normalize((string) $validated['public_phone']),
                'public_email' => ($validated['public_email'] ?? null) === null ? null : mb_strtolower((string) $validated['public_email']),
                'office_address' => $validated['office_address'] ?? null,
                'opening_hours' => $validated['opening_hours'] ?? null,
                'contact_email' => $validated['contact_email'] ?? null,
                'facebook_url' => $validated['facebook_url'] ?? null,
                'instagram_url' => $validated['instagram_url'] ?? null,
                'tiktok_url' => $validated['tiktok_url'] ?? null,
                'linkedin_url' => $validated['linkedin_url'] ?? null,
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

    private static function socialLinkRule(SocialNetwork $network): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($network): void {
            if (! is_string($value) || ! $network->accepts($value)) {
                $fail(__('Paste the link of a :network page, starting with https://.', ['network' => $network->label()]));
            }
        };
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
