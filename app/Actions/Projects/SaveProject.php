<?php

namespace App\Actions\Projects;

use App\Enums\Zone;
use App\Models\Project;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a project from the panel. The municipality is always
 * required here: only drafts created by the legacy import may lack it. A
 * draft may lack financing; a published project must stay complete. The slug
 * is set once, on creation, so links keep working after a rename.
 */
class SaveProject
{
    /** Up to 999.999.999.999 COP: fits easily in BIGINT UNSIGNED. */
    private const MONEY_PATTERN = '/^(\d{1,3}(\.\d{3}){0,3}|\d{1,12})$/';

    /** A TEXT column holds 65,535 bytes: 16,000 characters fit even at 4 bytes each. */
    private const DESCRIPTION_MAX_LENGTH = 16_000;

    public function __construct(private ProjectSlug $projectSlug) {}

    /**
     * @param  array<string, mixed>  $input  name, municipality_id, zone, description,
     *                                       reservation_amount ("5.000.000" or "5000000"),
     *                                       min_down_payment_percent, max_down_payment_installments,
     *                                       max_balance_installments, reservation_days
     *
     * @throws ValidationException
     */
    public function handle(?Project $project, array $input): Project
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        $mustBeComplete = $project?->isPublished() ?? false;
        $completeIfPublished = $mustBeComplete ? 'required' : 'nullable';

        /** @var array{name: string, municipality_id: int|string, zone: string, description: string|null, reservation_amount: string|null, min_down_payment_percent: int|string|null, max_down_payment_installments: int|string|null, max_balance_installments: int|string|null, reservation_days: int|string} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')],
            'zone' => ['required', Rule::enum(Zone::class)],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'reservation_amount' => [$completeIfPublished, 'string', 'regex:'.self::MONEY_PATTERN],
            'min_down_payment_percent' => [$completeIfPublished, 'integer', 'between:0,100'],
            'max_down_payment_installments' => [$completeIfPublished, 'integer', 'between:1,120'],
            'max_balance_installments' => [$completeIfPublished, 'integer', 'between:1,360'],
            'reservation_days' => ['required', 'integer', 'between:1,60'],
        ], [
            'reservation_amount.regex' => __('Write the amount in whole pesos, for example 5.000.000.'),
        ])->validate();

        $project ??= new Project;

        if (! $project->exists) {
            $project->slug = $this->projectSlug->for($validated['name']);
        }

        $project->forceFill([
            'name' => $validated['name'],
            'municipality_id' => (int) $validated['municipality_id'],
            'zone' => Zone::from($validated['zone']),
            'description' => $validated['description'],
            'reservation_amount' => $validated['reservation_amount'] === null
                ? null
                : (int) str_replace('.', '', $validated['reservation_amount']),
            'min_down_payment_percent' => self::toInt($validated['min_down_payment_percent']),
            'max_down_payment_installments' => self::toInt($validated['max_down_payment_installments']),
            'max_balance_installments' => self::toInt($validated['max_balance_installments']),
            'reservation_days' => (int) $validated['reservation_days'],
        ])->save();

        return $project;
    }

    private static function toInt(int|string|null $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
