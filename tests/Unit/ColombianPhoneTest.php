<?php

use App\Support\ColombianPhone;

it('stores Colombian numbers as +57 and ten digits', function (string $input, string $stored) {
    expect(ColombianPhone::normalize($input))->toBe($stored);
})->with([
    'mobile' => ['3001234567', '+573001234567'],
    'mobile with spaces' => ['300 123 4567', '+573001234567'],
    'mobile with +57' => ['+57 300 123 4567', '+573001234567'],
    'mobile with 57 and no plus' => ['57 3001234567', '+573001234567'],
    'mobile with dashes' => ['300-123-4567', '+573001234567'],
    'Bogotá landline' => ['(601) 234 5678', '+576012345678'],
    'Antioquia landline with +57' => ['+57 604 234 5678', '+576042345678'],
]);

it('rejects numbers that are not Colombian mobiles or landlines', function (string $input) {
    expect(ColombianPhone::normalize($input))->toBeNull();
})->with([
    'old seven-digit landline' => ['2345678'],
    'nine digits' => ['300123456'],
    'eleven digits' => ['30012345678'],
    'does not start with 3 or 60' => ['5001234567'],
    'unknown landline area' => ['6092345678'],
    'other country code' => ['+1 300 123 4567'],
    'letters' => ['300 ABC 4567'],
    'empty' => [''],
]);

it('accepts only mobiles for WhatsApp', function () {
    expect(ColombianPhone::normalize('300 123 4567', mobileOnly: true))->toBe('+573001234567')
        ->and(ColombianPhone::normalize('601 234 5678', mobileOnly: true))->toBeNull();
});

it('formats stored numbers for reading', function () {
    expect(ColombianPhone::format('+573001234567'))->toBe('+57 300 123 4567')
        ->and(ColombianPhone::format('+576012345678'))->toBe('+57 601 234 5678');
});
