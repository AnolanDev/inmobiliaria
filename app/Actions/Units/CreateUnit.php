<?php

namespace App\Actions\Units;

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitPriceChange;
use App\Models\User;
use App\Support\AreaInput;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Creates a unit from the panel (administrators only). The value per m² is
 * the project's reference unless another one is typed (an exception, such
 * as a corner lot). The first status and price go to the histories.
 */
class CreateUnit
{
    public function __construct(private UnitHistory $history) {}

    /**
     * @param  array{code?: mixed, type?: mixed, area_m2?: mixed, price_per_m2?: mixed, status?: mixed, description?: mixed}  $input
     *                                                                                                                                price_per_m2 empty: the project's reference value
     *
     * @throws ValidationException
     */
    public function handle(Project $project, array $input, User $actor): Unit
    {
        $code = UnitInput::code(is_string($input['code'] ?? null) ? $input['code'] : null);
        $area = UnitInput::area(is_string($input['area_m2'] ?? null) ? $input['area_m2'] : null);
        $pricePerM2 = UnitInput::pricePerM2(is_string($input['price_per_m2'] ?? null) ? $input['price_per_m2'] : null, $project);

        $validator = Validator::make($input, [
            'type' => ['required', Rule::enum(UnitType::class)],
            'status' => ['required', Rule::in([UnitStatus::Available->value, UnitStatus::Blocked->value])],
            'description' => ['nullable', 'string', 'max:'.UnitInput::DESCRIPTION_MAX_LENGTH],
        ]);

        $validator->after(function ($validator) use ($code, $area, $pricePerM2, $project): void {
            foreach (['code' => $code, 'area_m2' => $area, 'price_per_m2' => $pricePerM2] as $field => $result) {
                if ($result['error'] !== null) {
                    $validator->errors()->add($field, $result['error']);
                }
            }

            if ($code['value'] !== null && $project->units()->where('code', $code['value'])->exists()) {
                $validator->errors()->add('code', __('The project already has a unit with that code.'));
            }

            if ($area['value'] !== null && $pricePerM2['value'] !== null) {
                $error = UnitInput::price($area['value'], $pricePerM2['value'])['error'];

                if ($error !== null) {
                    $validator->errors()->add('price_per_m2', $error);
                }
            }
        });

        /** @var array{type: string, status: string, description?: string|null} $validated */
        $validated = $validator->validate();

        $areaHundredths = $area['value'] ?? throw new LogicException('The area was validated above.');
        $value = $pricePerM2['value'] ?? throw new LogicException('The value per m² was validated above.');

        $unit = new Unit;
        $unit->forceFill([
            'project_id' => $project->id,
            'code' => $code['value'],
            'type' => UnitType::from($validated['type']),
            'area_m2' => AreaInput::toDecimal($areaHundredths),
            'price_per_m2' => $value,
            'price_per_m2_is_custom' => $pricePerM2['custom'],
            'price' => UnitInput::price($areaHundredths, $value)['value'],
            'status' => UnitStatus::from($validated['status']),
            'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
        ]);

        try {
            DB::transaction(function () use ($unit, $actor): void {
                $unit->save();
                $this->history->status($unit, null, $unit->status, __('Created from the panel'), $actor);
                $this->history->price($unit, UnitPriceChange::SOURCE_CREATED, null, __('Created from the panel'), $actor);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => __('The project already has a unit with that code.')]);
        }

        return $unit;
    }
}
