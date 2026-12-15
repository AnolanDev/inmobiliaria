<?php

use App\Models\Country;
use App\Models\Municipality;

/*
 * Reference data loaded by a migration from database/data/divipola.csv
 * (DANE's DIVIPOLA). Public data, not customer data.
 */

it('loads Colombia with its 33 departments and 1,122 municipalities', function () {
    $colombia = Country::query()->where('code', 'CO')->sole();

    expect($colombia->name)->toBe('Colombia')
        ->and($colombia->departments()->count())->toBe(33)
        ->and(Municipality::query()->whereRelation('department', 'country_id', $colombia->id)->count())->toBe(1122);
});

it('keeps the DIVIPOLA codes and accented names', function () {
    $bogota = Municipality::query()->where('code', '11001')->sole();
    $medellin = Municipality::query()->where('code', '05001')->sole();

    expect($bogota->name)->toBe('Bogotá, D.C.')
        ->and($bogota->department->code)->toBe('11')
        ->and($medellin->name)->toBe('Medellín')
        ->and($medellin->department->name)->toBe('Antioquia');
});
