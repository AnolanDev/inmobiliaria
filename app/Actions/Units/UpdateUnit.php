<?php

namespace App\Actions\Units;

use App\Enums\UnitType;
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
 * Edits a unit. Administrators and editors change the description. Only
 * administrators, and only while the unit is not sold, correct its code,
 * type, area and value per m²: the caller passes those keys only for them.
 *
 * Every correction needs a note and goes to its history: code and type to
 * unit_corrections, area and value per m² (which change the price) to
 * unit_price_changes. A value per m² different from the project's
 * reference marks the unit as custom; the price is recalculated.
 */
class UpdateUnit
{
    private const DETAILS = ['code', 'type', 'area_m2', 'price_per_m2'];

    public function __construct(
        private LockUnit $lockUnit,
        private UnitHistory $history,
    ) {}

    /**
     * @param  array{description?: mixed, code?: mixed, type?: mixed, area_m2?: mixed, price_per_m2?: mixed, note?: mixed}  $input
     *
     * @throws ValidationException
     */
    public function handle(Unit $unit, array $input, User $actor): Unit
    {
        $changesDetails = array_intersect(array_keys($input), self::DETAILS) !== [];

        try {
            return DB::transaction(function () use ($unit, $input, $actor, $changesDetails): Unit {
                $locked = $this->lockUnit->handle($unit->id);

                $description = Validator::make($input, [
                    'description' => ['nullable', 'string', 'max:'.UnitInput::DESCRIPTION_MAX_LENGTH],
                ])->validate()['description'] ?? null;

                $locked->description = filled($description) ? trim((string) $description) : null;

                if ($changesDetails) {
                    $this->changeDetails($locked, $input, $actor);
                }

                $locked->save();
                $unit->setRawAttributes($locked->getAttributes(), sync: true);

                return $unit;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => __('The project already has a unit with that code.')]);
        }
    }

    /**
     * @param  array{code?: mixed, type?: mixed, area_m2?: mixed, price_per_m2?: mixed, note?: mixed}  $input
     *
     * @throws ValidationException
     */
    private function changeDetails(Unit $unit, array $input, User $actor): void
    {
        $code = UnitInput::code(is_string($input['code'] ?? null) ? $input['code'] : null);
        $area = UnitInput::area(is_string($input['area_m2'] ?? null) ? $input['area_m2'] : null);
        $typedValue = trim(is_string($input['price_per_m2'] ?? null) ? $input['price_per_m2'] : '');
        $pricePerM2 = $typedValue === ''
            ? ['value' => null, 'custom' => false, 'error' => __('Write the value per m² of this unit.')]
            : UnitInput::pricePerM2($typedValue, $unit->project);

        $validator = Validator::make($input, [
            'type' => ['required', Rule::enum(UnitType::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $validator->after(function ($validator) use ($unit, $code, $area, $pricePerM2): void {
            foreach (['code' => $code, 'area_m2' => $area, 'price_per_m2' => $pricePerM2] as $field => $result) {
                if ($result['error'] !== null) {
                    $validator->errors()->add($field, $result['error']);
                }
            }

            if ($code['value'] !== null && $unit->project->units()->where('code', $code['value'])->whereKeyNot($unit->id)->exists()) {
                $validator->errors()->add('code', __('The project already has a unit with that code.'));
            }

            if ($area['value'] !== null && $pricePerM2['value'] !== null) {
                $error = UnitInput::price($area['value'], $pricePerM2['value'])['error'];

                if ($error !== null) {
                    $validator->errors()->add('price_per_m2', $error);
                }
            }
        });

        /** @var array{type: string, note?: string|null} $validated */
        $validated = $validator->validate();

        $newCode = $code['value'] ?? throw new LogicException('The code was validated above.');
        $newType = UnitType::from($validated['type']);
        $newArea = $area['value'] ?? throw new LogicException('The area was validated above.');
        $newValue = $pricePerM2['value'] ?? throw new LogicException('The value per m² was validated above.');

        $codeChanged = $newCode !== $unit->code;
        $typeChanged = $newType !== $unit->type;
        $areaChanged = $newArea !== $unit->areaHundredths();
        $valueChanged = $newValue !== $unit->price_per_m2;

        if (! $codeChanged && ! $typeChanged && ! $areaChanged && ! $valueChanged) {
            return;
        }

        if ($unit->isSold()) {
            throw ValidationException::withMessages([
                'unit' => __('A sold unit keeps its code, type, area and price.'),
            ]);
        }

        $note = trim((string) ($validated['note'] ?? ''));

        if ($note === '') {
            throw ValidationException::withMessages([
                'note' => __('Write why the code, type, area or value per m² changes.'),
            ]);
        }

        if ($codeChanged) {
            $this->history->correction($unit, 'code', $unit->code, $newCode, $note, $actor);
            $unit->code = $newCode;
        }

        if ($typeChanged) {
            $this->history->correction($unit, 'type', $unit->type->value, $newType->value, $note, $actor);
            $unit->type = $newType;
        }

        if ($areaChanged || $valueChanged) {
            $before = UnitHistory::pricing($unit);

            $unit->forceFill([
                'area_m2' => AreaInput::toDecimal($newArea),
                'price_per_m2' => $newValue,
                'price_per_m2_is_custom' => $valueChanged ? $pricePerM2['custom'] : $unit->price_per_m2_is_custom,
                'price' => UnitInput::price($newArea, $newValue)['value'],
            ]);

            $this->history->price($unit, UnitPriceChange::SOURCE_EDIT, $before, $note, $actor);
        }
    }
}
