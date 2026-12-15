<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The CHECK constraints protect advisor profiles even from writes that skip
 * the application (imports, phpMyAdmin).
 */

/**
 * @param  array<string, mixed>  $overrides
 */
function insertAdvisorRow(array $overrides = []): void
{
    DB::table('advisors')->insert(array_merge([
        'name' => 'Asesor de Prueba',
        'phone' => '+573005551234',
        'whatsapp' => '+573005551234',
        'is_public' => true,
        'public_authorized_at' => now(),
    ], $overrides));
}

it('accepts a mobile, a landline and a private profile without authorization', function () {
    insertAdvisorRow();
    insertAdvisorRow(['phone' => '+576015551234', 'whatsapp' => null]);
    insertAdvisorRow(['is_public' => false, 'public_authorized_at' => null, 'phone' => null]);

    expect(DB::table('advisors')->count())->toBe(3);
});

it('rejects invalid rows with the right constraint', function (array $overrides, string $constraint) {
    expect(fn () => insertAdvisorRow($overrides))
        ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
})->with([
    'public without authorization' => [['public_authorized_at' => null], 'advisors_public_is_authorized'],
    'phone without +57' => [['phone' => '3005551234'], 'advisors_phone_valid'],
    'phone with seven digits' => [['phone' => '+572345678'], 'advisors_phone_valid'],
    'unknown landline area' => [['phone' => '+576095551234'], 'advisors_phone_valid'],
    'WhatsApp on a landline' => [['whatsapp' => '+576015551234'], 'advisors_whatsapp_valid'],
]);
