<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The site settings are one row, and the trust figures at most four: the
 * database keeps both rules even for writes that skip the application.
 */

it('starts with the single settings row, empty', function () {
    expect(DB::table('site_settings')->pluck('id')->all())->toBe([1])
        ->and(DB::table('site_settings')->value('trade_name'))->toBeNull();
});

it('rejects a second settings row', function () {
    expect(fn () => DB::table('site_settings')->insert(['id' => 2]))
        ->toThrow(QueryException::class, 'CONSTRAINT `site_settings_single_row` failed');
});

it('rejects inconsistent settings with the right constraint', function (array $values, string $constraint) {
    expect(fn () => DB::table('site_settings')->where('id', 1)->update($values))
        ->toThrow(QueryException::class, 'CONSTRAINT `'.$constraint.'` failed');
})->with([
    'logo without size' => [['logo_path' => 'site/logo.webp'], 'site_settings_logo_complete'],
    'size without logo' => [['logo_width' => 200, 'logo_height' => 80], 'site_settings_logo_complete'],
    'custom icon without files' => [['icon_is_custom' => true], 'site_settings_custom_icon_has_files'],
    'highlight without title' => [['hero_highlight' => 'lote'], 'site_settings_highlight_needs_title'],
    'landline as WhatsApp' => [['whatsapp_number' => '+576015551234'], 'site_settings_whatsapp_valid'],
    'WhatsApp without +57' => [['whatsapp_number' => '3005551234'], 'site_settings_whatsapp_valid'],
    'public phone without +57' => [['public_phone' => '6015551234'], 'site_settings_public_phone_valid'],
    'public phone too short' => [['public_phone' => '+57300555'], 'site_settings_public_phone_valid'],
    'public phone that is neither mobile nor landline' => [['public_phone' => '+575015551234'], 'site_settings_public_phone_valid'],
]);

it('takes a mobile or a landline as the public phone', function (string $phone) {
    DB::table('site_settings')->where('id', 1)->update(['public_phone' => $phone]);

    expect(DB::table('site_settings')->value('public_phone'))->toBe($phone);
})->with(['mobile' => '+573005551234', 'landline' => '+576015551234']);

it('keeps at most four trust figures, one per position', function () {
    foreach ([1, 2, 3, 4] as $position) {
        DB::table('site_figures')->insert(['value' => '+'.$position, 'label' => 'Cifra inventada', 'sort_order' => $position]);
    }

    expect(fn () => DB::table('site_figures')->insert(['value' => '+5', 'label' => 'Quinta', 'sort_order' => 5]))
        ->toThrow(QueryException::class, 'CONSTRAINT `site_figures_position_valid` failed')
        ->and(fn () => DB::table('site_figures')->insert(['value' => '+0', 'label' => 'Cero', 'sort_order' => 0]))
        ->toThrow(QueryException::class, 'CONSTRAINT `site_figures_position_valid` failed')
        ->and(fn () => DB::table('site_figures')->insert(['value' => '+9', 'label' => 'Repetida', 'sort_order' => 2]))
        ->toThrow(QueryException::class, 'Duplicate entry');
});
