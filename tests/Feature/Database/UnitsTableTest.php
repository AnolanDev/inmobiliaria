<?php

use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use App\Support\AreaInput;
use App\Support\UnitPrice;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints and triggers protect units and their histories even
 * from writes that skip the application (imports, phpMyAdmin).
 */

/**
 * @param  array<string, mixed>  $overrides
 */
function insertUnitRow(array $overrides = []): int
{
    return DB::table('units')->insertGetId(array_merge([
        'project_id' => Project::factory()->create()->id,
        'code' => 'A-01',
        'type' => 'lot',
        'area_m2' => '212.35',
        'price_per_m2' => 350_000,
        'price' => 74_323_000,
        'status' => 'available',
    ], $overrides));
}

it('accepts a unit whose price is the rounded product', function () {
    insertUnitRow();

    expect(DB::table('units')->count())->toBe(1);
});

it('rejects invalid units with the right constraint', function (array $overrides, string $constraint) {
    expect(fn () => insertUnitRow($overrides))
        ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
})->with([
    'unknown type' => [['type' => 'warehouse'], 'units_type_valid'],
    'unknown status' => [['status' => 'reserved'], 'units_status_valid'],
    'no area' => [['area_m2' => '0.00', 'price' => 0], 'units_area_positive'],
    'no value per m²' => [['price_per_m2' => 0, 'price' => 0], 'units_price_per_m2_positive'],
    'typed price' => [['price' => 75_000_000], 'units_price_is_computed'],
    'price not rounded' => [['price' => 74_322_500], 'units_price_is_computed'],
    'price rounded down at 500' => [['price' => 74_322_000], 'units_price_is_computed'],
    'price of 0' => [['area_m2' => '0.01', 'price_per_m2' => 1_000, 'price' => 0], 'units_price_is_computed'],
]);

it('rounds in the database exactly as the application does', function (string $area, int $pricePerM2) {
    $hundredths = (int) AreaInput::parse($area);

    insertUnitRow([
        'area_m2' => AreaInput::toDecimal($hundredths),
        'price_per_m2' => $pricePerM2,
        'price' => UnitPrice::for($hundredths, $pricePerM2),
    ]);

    $computed = DB::table('units')->selectRaw('ROUND(area_m2 * price_per_m2, -3) AS price')->sole();

    expect((int) $computed->price)->toBe(UnitPrice::for($hundredths, $pricePerM2));
})->with([
    'the plan example' => ['212,35', 350_000],
    'exactly 500' => ['0,5', 1_000],
    'exactly 1.500' => ['1,5', 1_000],
    'just below 500' => ['1234,49', 1_000],
    'odd area and value' => ['96,57', 1_234_567],
    'large' => ['10000000', 100_000_000],
]);

it('refuses two units with the same code in a project, regardless of case', function () {
    $projectId = Project::factory()->create()->id;
    insertUnitRow(['project_id' => $projectId, 'code' => 'A-01']);

    expect(fn () => insertUnitRow(['project_id' => $projectId, 'code' => 'a-01']))
        ->toThrow(UniqueConstraintViolationException::class);

    insertUnitRow(['code' => 'A-01']);
    expect(DB::table('units')->where('code', 'A-01')->count())->toBe(2);
});

it('refuses a reference value per m² of 0', function () {
    expect(fn () => Project::factory()->create(['reference_price_per_m2' => 0]))
        ->toThrow(QueryException::class, 'CONSTRAINT `projects_reference_price_per_m2_positive` failed');
});

/**
 * @return array<string, array<string, mixed>>
 */
function historyRows(int $unitId, int $userId): array
{
    return [
        'unit_events' => [
            'unit_id' => $unitId, 'user_id' => $userId, 'from_status' => null, 'to_status' => 'available',
            'note' => 'Creada desde el panel', 'occurred_at' => now(),
        ],
        'unit_price_changes' => [
            'unit_id' => $unitId, 'user_id' => $userId, 'source' => 'created',
            'area_m2_after' => '212.35', 'price_per_m2_after' => 350_000, 'price_after' => 74_323_000, 'custom_after' => false,
            'note' => 'Creada desde el panel', 'occurred_at' => now(),
        ],
        'unit_corrections' => [
            'unit_id' => $unitId, 'user_id' => $userId, 'field' => 'code', 'old_value' => 'A-1', 'new_value' => 'A-01',
            'note' => 'Código mal escrito', 'occurred_at' => now(),
        ],
    ];
}

describe('histories', function () {
    it('are append-only: rows cannot be changed or deleted', function (string $table) {
        $unit = Unit::factory()->create();
        $row = historyRows($unit->id, User::factory()->create()->id)[$table];
        $id = DB::table($table)->insertGetId($row);

        expect(fn () => DB::table($table)->where('id', $id)->update(['note' => 'Otra nota']))
            ->toThrow(QueryException::class, $table.' is append-only: rows cannot be changed')
            ->and(fn () => DB::table($table)->where('id', $id)->delete())
            ->toThrow(QueryException::class, $table.' is append-only: rows cannot be deleted')
            ->and(DB::table($table)->where('id', $id)->value('note'))->toBe($row['note']);
    })->with(['unit_events', 'unit_price_changes', 'unit_corrections']);

    it('keep a unit with history from being deleted', function () {
        $unit = Unit::factory()->create();
        DB::table('unit_events')->insert(historyRows($unit->id, User::factory()->create()->id)['unit_events']);

        expect(fn () => DB::table('units')->where('id', $unit->id)->delete())->toThrow(QueryException::class);
    });

    it('require a note', function (string $table, string $constraint) {
        $row = historyRows(Unit::factory()->create()->id, User::factory()->create()->id)[$table];

        expect(fn () => DB::table($table)->insert(['note' => ''] + $row))
            ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
    })->with([
        ['unit_events', 'unit_events_note_present'],
        ['unit_price_changes', 'unit_price_changes_note_present'],
        ['unit_corrections', 'unit_corrections_note_present'],
    ]);

    it('accept only known statuses and fields', function (string $table, array $overrides, string $constraint) {
        $row = array_merge(historyRows(Unit::factory()->create()->id, User::factory()->create()->id)[$table], $overrides);

        expect(fn () => DB::table($table)->insert($row))
            ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
    })->with([
        'unknown status before' => ['unit_events', ['from_status' => 'reserved'], 'unit_events_from_status_valid'],
        'unknown status after' => ['unit_events', ['to_status' => 'reserved'], 'unit_events_to_status_valid'],
        'unknown corrected field' => ['unit_corrections', ['field' => 'price'], 'unit_corrections_field_valid'],
    ]);

    it('record the price before a change, and only after creation without one', function (array $overrides, ?string $constraint) {
        $row = array_merge(historyRows(Unit::factory()->create()->id, User::factory()->create()->id)['unit_price_changes'], $overrides);

        if ($constraint === null) {
            DB::table('unit_price_changes')->insert($row);
            expect(DB::table('unit_price_changes')->count())->toBe(1);
        } else {
            expect(fn () => DB::table('unit_price_changes')->insert($row))
                ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
        }
    })->with([
        'an edit with the price before' => [['source' => 'edit', 'area_m2_before' => '200.00', 'price_per_m2_before' => 350_000, 'price_before' => 70_000_000, 'custom_before' => false], null],
        'an edit without the price before' => [['source' => 'edit'], 'unit_price_changes_before_matches_source'],
        'a creation with a price before' => [['price_before' => 70_000_000], 'unit_price_changes_before_matches_source'],
        'an unknown source' => [['source' => 'magic'], 'unit_price_changes_source_valid'],
    ]);
});
