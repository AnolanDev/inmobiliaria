<?php

namespace App\Actions\Projects;

use App\Enums\DeedType;
use App\Models\Project;
use App\Models\ProjectPriceInclusion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The legal details of a project: deed type (with its own text for
 * "other"), subdivision license number and date, and what the price
 * includes (at most 8 lines, in order). Only administrators: the caller
 * checks ProjectPolicy::manageLegalInfo; the project form calls it inside
 * the project's transaction.
 */
class SaveProjectLegalInfo
{
    /**
     * @param  array{deed_type: string|null, deed_type_other: string|null, subdivision_license_number: string|null, subdivision_license_date: string|null, price_inclusions: list<string>}  $input
     *
     * @throws ValidationException
     */
    public function handle(Project $project, array $input): void
    {
        $clean = fn (?string $value): ?string => ($value = trim((string) $value)) === '' ? null : $value;

        $data = [
            'deed_type' => $clean($input['deed_type']),
            'deed_type_other' => $clean($input['deed_type_other']),
            'subdivision_license_number' => $clean($input['subdivision_license_number']),
            'subdivision_license_date' => $clean($input['subdivision_license_date']),
            'price_inclusions' => array_values(array_filter(array_map($clean, $input['price_inclusions']), fn (?string $line): bool => $line !== null)),
        ];

        if ($data['deed_type'] !== DeedType::Other->value) {
            $data['deed_type_other'] = null;
        }

        Validator::make($data, [
            'deed_type' => ['nullable', Rule::enum(DeedType::class)],
            'deed_type_other' => [Rule::requiredIf($data['deed_type'] === DeedType::Other->value), 'nullable', 'string', 'max:120'],
            'subdivision_license_number' => ['required_with:subdivision_license_date', 'nullable', 'string', 'max:60'],
            // Today in Bogotá, not in UTC: after 19:00 there, UTC is already tomorrow.
            'subdivision_license_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now(config()->string('app.display_timezone'))->toDateString()],
            'price_inclusions' => ['array', 'max:'.ProjectPriceInclusion::MAX],
            'price_inclusions.*' => ['string', 'max:120'],
        ], [
            'deed_type_other.required' => __('Write the deed type.'),
            'subdivision_license_number.required_with' => __('Write the license number too.'),
            'price_inclusions.max' => __('Up to :max lines.', ['max' => ProjectPriceInclusion::MAX]),
        ], [
            'price_inclusions.*' => __('line'),
        ])->validate();

        DB::transaction(function () use ($project, $data): void {
            $project->forceFill([
                'deed_type' => $data['deed_type'] === null ? null : DeedType::from($data['deed_type']),
                'deed_type_other' => $data['deed_type_other'],
                'subdivision_license_number' => $data['subdivision_license_number'],
                'subdivision_license_date' => $data['subdivision_license_date'],
            ])->save();

            ProjectPriceInclusion::query()->where('project_id', $project->id)->delete();

            foreach ($data['price_inclusions'] as $index => $label) {
                (new ProjectPriceInclusion)->forceFill([
                    'project_id' => $project->id,
                    'label' => $label,
                    'sort_order' => $index + 1,
                ])->save();
            }
        });

        $project->unsetRelation('priceInclusions');
    }
}
