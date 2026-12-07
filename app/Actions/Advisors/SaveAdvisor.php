<?php

namespace App\Actions\Advisors;

use App\Enums\SocialNetwork;
use App\Models\Advisor;
use App\Models\Reservation;
use App\Support\ColombianPhone;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates an advisor profile from the panel.
 *
 * Contact data is personal (Ley 1581): a profile becomes public only when
 * the form confirms that the advisor authorized it, and that moment is
 * recorded in public_authorized_at. Making the profile private again keeps
 * the date of the last authorization.
 */
class SaveAdvisor
{
    /**
     * @param  array{name?: mixed, email?: mixed, phone?: mixed, whatsapp?: mixed, social_links?: mixed, sort_order?: mixed, user_id?: mixed, is_public?: mixed, public_authorization?: mixed}  $input
     *
     * @throws ValidationException
     */
    public function handle(?Advisor $advisor, array $input): Advisor
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);

        if (is_array($input['social_links'] ?? null)) {
            $input['social_links'] = array_map(fn (mixed $url): mixed => is_string($url) && trim($url) !== '' ? trim($url) : null, $input['social_links']);
        }

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', self::phoneRule(mobileOnly: false)],
            'whatsapp' => ['nullable', 'string', 'max:30', self::phoneRule(mobileOnly: true)],
            'social_links' => ['nullable', 'array:'.implode(',', array_column(SocialNetwork::cases(), 'value'))],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('advisors', 'user_id')->ignore($advisor?->id)],
            'is_public' => ['boolean'],
            'public_authorization' => ['boolean'],
        ];

        foreach (SocialNetwork::cases() as $network) {
            $rules['social_links.'.$network->value] = ['nullable', 'string', 'max:255', self::socialLinkRule($network)];
        }

        $validator = Validator::make($input, $rules, [
            'user_id.unique' => __('That account already has an advisor profile.'),
        ]);

        $validator->after(function ($validator) use ($input, $advisor): void {
            // Reservations are kept with their account: unlinking it would let the profile be deleted.
            $linked = $advisor?->user_id;
            $requested = is_numeric($input['user_id'] ?? null) ? (int) $input['user_id'] : null;

            if ($linked !== null && $requested !== $linked && Reservation::query()->where('user_id', $linked)->exists()) {
                $validator->errors()->add('user_id', __('The linked account has reservations: it cannot be unlinked or changed.'));
            }

            if (($input['is_public'] ?? false) && ! ($input['public_authorization'] ?? false)) {
                $validator->errors()->add('public_authorization', __('To make the profile public, confirm that the advisor authorized publishing their contact data.'));
            }
        });

        /** @var array{name: string, email: string|null, phone: string|null, whatsapp: string|null, social_links?: array<string, string|null>|null, sort_order: int|string|null, user_id: int|string|null, is_public?: bool|int|string} $validated */
        $validated = $validator->validate();

        $advisor ??= new Advisor;
        $linked = $advisor->user_id;
        $userId = $validated['user_id'] === null ? null : (int) $validated['user_id'];
        $isPublic = (bool) ($validated['is_public'] ?? false);

        DB::transaction(function () use ($advisor, $validated, $linked, $userId, $isPublic): void {
            // Checked again with the account locked: a reservation registered after the validation.
            if ($linked !== null && $userId !== $linked && DeleteAdvisor::accountHasReservations($linked)) {
                throw ValidationException::withMessages(['user_id' => __('The linked account has reservations: it cannot be unlinked or changed.')]);
            }

            // Becoming public records the authorization; becoming private keeps the date.
            if ($isPublic && ! $advisor->is_public) {
                $advisor->forceFill(['public_authorized_at' => now()]);
            }

            $advisor->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'] === null ? null : mb_strtolower($validated['email']),
                'phone' => $validated['phone'] === null ? null : ColombianPhone::normalize($validated['phone']),
                'whatsapp' => $validated['whatsapp'] === null ? null : ColombianPhone::normalize($validated['whatsapp'], mobileOnly: true),
                'social_links' => self::socialLinks($validated['social_links'] ?? null),
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'user_id' => $userId,
                'is_public' => $isPublic,
            ])->save();
        });

        return $advisor;
    }

    private static function phoneRule(bool $mobileOnly): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($mobileOnly): void {
            if (! is_string($value) || ColombianPhone::normalize($value, $mobileOnly) === null) {
                $fail($mobileOnly
                    ? __('Write a Colombian mobile number: 10 digits starting with 3.')
                    : __('Write a Colombian number of 10 digits: a mobile (3…) or a landline (60…).'));
            }
        };
    }

    private static function socialLinkRule(SocialNetwork $network): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($network): void {
            if (! is_string($value) || ! $network->accepts($value)) {
                $fail(__('Paste the link of a :network profile, starting with https://.', ['network' => $network->label()]));
            }
        };
    }

    /**
     * @param  array<string, string|null>|null  $links
     * @return array<string, string>|null null when there are none
     */
    private static function socialLinks(?array $links): ?array
    {
        $links = array_filter($links ?? [], fn (?string $url): bool => $url !== null);

        return $links === [] ? null : $links;
    }
}
