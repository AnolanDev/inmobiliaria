<?php

namespace App\Actions\Projects;

use App\Enums\Zone;
use App\Models\Project;
use App\Support\MoneyInput;
use App\Support\UnitPrice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a project from the panel. The municipality is always
 * required here: only drafts created by the legacy import may lack it. A
 * draft may lack its financing terms; a published project must stay
 * complete. The slug is set once, on creation, so links keep working after a
 * rename.
 *
 * The financing terms are fixed for every unit of the project: customers do
 * not pick a percent or a number of installments.
 */
class SaveProject
{
    /** A TEXT column holds 65,535 bytes: 16,000 characters fit even at 4 bytes each. */
    private const DESCRIPTION_MAX_LENGTH = 16_000;

    public const SUMMARY_MAX_LENGTH = 280;

    public function __construct(private ProjectSlug $projectSlug) {}

    /**
     * @param  array<string, mixed>  $input  name, municipality_id, zone, description, summary,
     *                                       reservation_amount ("5.000.000" or "5000000"),
     *                                       down_payment_percent, down_payment_installments,
     *                                       balance_installments and, only when the caller may
     *                                       change the internal rules, reservation_days and
     *                                       reference_price_per_m2 (left out, the current value
     *                                       or the default stays)
     *
     * @throws ValidationException
     */
    public function handle(?Project $project, array $input): Project
    {
        $input = array_map(fn (mixed $value): mixed => $value === '' ? null : $value, $input);
        $completeIfPublished = ($project?->isPublished() ?? false) ? 'required' : 'nullable';

        /** @var array{name: string, municipality_id: int|string, zone: string, description: string|null, summary?: string|null, reservation_amount: string|null, down_payment_percent: int|string|null, down_payment_installments: int|string|null, balance_installments: int|string|null, reservation_days?: int|string, reference_price_per_m2?: string|null} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')],
            'zone' => ['required', Rule::enum(Zone::class)],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
            'summary' => ['sometimes', 'nullable', 'string', 'max:'.self::SUMMARY_MAX_LENGTH],
            'reservation_amount' => [$completeIfPublished, 'string', 'regex:'.MoneyInput::PATTERN],
            'down_payment_percent' => [$completeIfPublished, 'integer', 'between:1,100'],
            'down_payment_installments' => [$completeIfPublished, 'integer', 'between:1,120'],
            'balance_installments' => [$completeIfPublished, 'integer', 'between:1,360'],
            'reservation_days' => ['sometimes', 'required', 'integer', 'between:1,60'],
            'reference_price_per_m2' => ['sometimes', 'nullable', 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                $pesos = is_string($value) ? MoneyInput::parse($value) : null;

                if ($pesos === null || $pesos < UnitPrice::MIN_PRICE_PER_M2 || $pesos > UnitPrice::MAX_PRICE_PER_M2) {
                    $fail(__('Write the value per m² in whole pesos, between $ 1.000 and $ 100.000.000.'));
                }
            }],
        ], [
            'reservation_amount.regex' => __('Write the amount in whole pesos, for example 5.000.000.'),
        ])->validate();

        $project ??= new Project;

        if (! $project->exists) {
            $project->slug = $this->projectSlug->for($validated['name']);
            // New projects go to the end of the manual order of the site.
            $project->sort_order = (int) Project::query()->max('sort_order') + 1;
        }

        if (array_key_exists('summary', $validated)) {
            $summary = trim((string) preg_replace('/\s+/u', ' ', (string) $validated['summary']));
            $project->summary = $summary === '' ? null : $summary;
        }

        if (array_key_exists('reservation_days', $validated)) {
            $project->reservation_days = (int) $validated['reservation_days'];
        }

        // Never reprices existing units: ApplyReferencePriceToUnits does, when asked.
        if (array_key_exists('reference_price_per_m2', $validated)) {
            $project->reference_price_per_m2 = MoneyInput::parse($validated['reference_price_per_m2']);
        }

        $project->forceFill([
            'name' => $validated['name'],
            'municipality_id' => (int) $validated['municipality_id'],
            'zone' => Zone::from($validated['zone']),
            'description' => $validated['description'],
            'reservation_amount' => MoneyInput::parse($validated['reservation_amount']),
            'down_payment_percent' => self::toInt($validated['down_payment_percent']),
            'down_payment_installments' => self::toInt($validated['down_payment_installments']),
            'balance_installments' => self::toInt($validated['balance_installments']),
        ])->save();

        return $project;
    }

    private static function toInt(int|string|null $value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
