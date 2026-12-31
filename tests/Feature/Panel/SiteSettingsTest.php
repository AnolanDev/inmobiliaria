<?php

use App\Models\SiteFigure;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * The site settings page (administrators only): texts, general contact and
 * trust figures saved together; logo and icon uploaded on their own, PNG or
 * WebP only, kept without their names and turned into the favicons.
 */

function siteSettingsPage(User $actor): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.site-settings');
}

function storedSettings(): SiteSetting
{
    return SiteSetting::query()->findOrFail(SiteSetting::ID);
}

/**
 * An invented PNG: a blue square in the middle of a transparent canvas.
 */
function transparentPng(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, intdiv($width, 4), intdiv($height, 4), intdiv($width * 3, 4), intdiv($height * 3, 4), (int) imagecolorallocate($image, 20, 60, 160));

    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

/**
 * An invented PNG carrying a tEXt chunk with $marker, right after IHDR
 * (8-byte signature + 25-byte IHDR chunk).
 */
function pngWithText(string $marker): string
{
    $png = fakeImageBytes(64, 64, 'png');
    $data = 'Comment'."\0".$marker;
    $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));

    return substr($png, 0, 33).$chunk.substr($png, 33);
}

/**
 * The alpha of the top-left pixel: 127 is fully transparent, 0 opaque.
 */
function cornerAlpha(string $bytes): int
{
    $image = imagecreatefromstring($bytes);
    assert($image instanceof GdImage);

    return (imagecolorat($image, 0, 0) >> 24) & 0x7F;
}

/**
 * @return array<int, string> the stored favicon PNGs by size
 */
function storedIcons(string $token): array
{
    return collect([512, 192, 180, 32])
        ->mapWithKeys(fn (int $size): array => [$size => (string) Storage::disk('public')->get(SiteSetting::iconPath($token, $size))])
        ->all();
}

describe('access', function () {
    it('is only for administrators', function (string $role, bool $allowed) {
        $user = User::factory()->{$role}()->create();

        $page = $this->actingAs($user)->get(route('site-settings.edit'));
        $menu = $this->actingAs($user)->get(route('dashboard'));

        if ($allowed) {
            $page->assertOk()->assertSee(__('Trust figures'));
            $menu->assertSee('data-test="nav-site-settings"', escape: false);
        } else {
            $page->assertForbidden();
            $menu->assertDontSee('data-test="nav-site-settings"', escape: false);
        }
    })->with([
        'admin' => ['admin', true],
        'editor' => ['editor', false],
        'advisor' => ['advisor', false],
    ]);

    it('checks each action on its own, not only when the page opens', function (string $action) {
        Storage::fake('public');
        $page = siteSettingsPage(User::factory()->admin()->create())->call('addFigure');
        $key = $page->get('figures')[0]['key'];

        // The session changes hands after the page was opened.
        $this->actingAs(User::factory()->editor()->create());

        match ($action) {
            'save' => $page->set('tradeName', 'Tierras Inventadas')->call('save')->assertForbidden(),
            'add figure' => $page->call('addFigure')->assertForbidden(),
            'remove figure' => $page->call('removeFigure', $key)->assertForbidden(),
            'move figure' => $page->call('moveFigure', $key, 0)->assertForbidden(),
            'upload logo' => $page->set('logo', fakePhoto('logo.png', 200, 80, 'png'))->call('saveLogo')->assertForbidden(),
            'remove logo' => $page->call('removeLogo')->assertForbidden(),
            'upload icon' => $page->set('icon', fakePhoto('icono.png', 64, 64, 'png'))->call('saveIcon')->assertForbidden(),
            'remove icon' => $page->call('removeIcon')->assertForbidden(),
            'upload dark logo' => $page->set('darkLogo', fakePhoto('logo-claro.png', 200, 80, 'png'))->call('saveDarkLogo')->assertForbidden(),
            'remove dark logo' => $page->call('removeDarkLogo')->assertForbidden(),
        };

        expect(storedSettings()->trade_name)->toBeNull()
            ->and(storedSettings()->logo_path)->toBeNull()
            ->and(storedSettings()->icon_token)->toBeNull()
            ->and(storedSettings()->dark_logo_path)->toBeNull();
    })->with(['save', 'add figure', 'remove figure', 'move figure', 'upload logo', 'remove logo', 'upload icon', 'remove icon', 'upload dark logo', 'remove dark logo']);
});

describe('texts and contact', function () {
    it('saves the texts, the general contact and the figures in their order', function () {
        $admin = User::factory()->admin()->create();
        $page = siteSettingsPage($admin)
            ->set('tradeName', 'Tierras Inventadas')
            ->set('heroTitle', 'Su finca inventada está aquí')
            ->set('heroHighlight', 'finca inventada')
            ->set('heroSubtitle', 'Subtítulo inventado.')
            ->set('whatsappNumber', '300 555 1234')
            ->set('contactEmail', 'avisos@example.com')
            ->call('addFigure')
            ->call('addFigure');
        [$first, $second] = $page->get('figures');

        $page->set('figures.0.value', '+300')->set('figures.0.label', 'familias inventadas')
            ->set('figures.1.value', '12')->set('figures.1.label', 'años inventados')
            ->call('moveFigure', $second['key'], 0)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('whatsappNumber', '+57 300 555 1234');

        $settings = storedSettings();

        expect($settings->only(['trade_name', 'hero_title', 'hero_highlight', 'hero_subtitle', 'whatsapp_number', 'contact_email', 'updated_by']))->toBe([
            'trade_name' => 'Tierras Inventadas',
            'hero_title' => 'Su finca inventada está aquí',
            'hero_highlight' => 'finca inventada',
            'hero_subtitle' => 'Subtítulo inventado.',
            'whatsapp_number' => '+573005551234',
            'contact_email' => 'avisos@example.com',
            'updated_by' => $admin->id,
        ])->and(SiteFigure::query()->orderBy('sort_order')->get(['value', 'label', 'sort_order'])->toArray())->toBe([
            ['value' => '12', 'label' => 'años inventados', 'sort_order' => 1],
            ['value' => '+300', 'label' => 'familias inventadas', 'sort_order' => 2],
        ]);
    });

    it('leaves empty fields empty, so the site uses its neutral values', function () {
        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['trade_name' => 'Nombre Viejo', 'whatsapp_number' => '+573005551234']);
        SiteFigure::query()->create(['value' => '+1', 'label' => 'Vieja', 'sort_order' => 1]);

        siteSettingsPage(User::factory()->admin()->create())
            ->set('tradeName', '  ')
            ->set('whatsappNumber', '')
            ->set('figures', [['key' => 'a', 'value' => ' ', 'label' => '']])
            ->call('save')
            ->assertHasNoErrors();

        expect(storedSettings()->trade_name)->toBeNull()
            ->and(storedSettings()->whatsapp_number)->toBeNull()
            ->and(SiteFigure::query()->count())->toBe(0);
    });

    it('rejects invalid values without saving anything', function (string $property, mixed $value, string $error) {
        $page = siteSettingsPage(User::factory()->admin()->create())
            ->set('tradeName', 'Tierras Inventadas')
            ->set('heroTitle', 'Encuentre su finca');

        $page->set($property, $value)->call('save')->assertHasErrors($error);

        expect(storedSettings()->trade_name)->toBeNull();
    })->with([
        'highlight not in the title' => ['heroHighlight', 'lote ideal', 'heroHighlight'],
        'highlight with other capitals' => ['heroHighlight', 'Finca', 'heroHighlight'],
        'landline as WhatsApp' => ['whatsappNumber', '601 555 1234', 'whatsappNumber'],
        'invalid email' => ['contactEmail', 'avisos-en-ninguna-parte', 'contactEmail'],
        'figure without text' => ['figures', [['key' => 'a', 'value' => '+300', 'label' => '']], 'figures.0.label'],
        'five figures' => ['figures', array_map(fn (int $n): array => ['key' => "k{$n}", 'value' => "+{$n}", 'label' => "Cifra {$n}"], range(1, 5)), 'figures'],
    ]);

    it('previews the cover title escaped', function () {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('heroTitle', 'Su <i>finca</i> inventada')
            ->set('heroHighlight', 'inventada')
            ->assertSeeHtml('Su &lt;i&gt;finca&lt;/i&gt; <span class="text-accent">inventada</span>')
            ->assertDontSeeHtml('<i>finca</i>');
    });

    it('offers at most four figures', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());

        foreach (range(1, 5) as $ignored) {
            $page->call('addFigure');
        }

        expect($page->get('figures'))->toHaveCount(SiteFigure::MAX);
        $page->assertDontSee('data-test="add-figure-button"', escape: false);
    });
});

it('sends to "Orden en el sitio" to choose the projects of the cover', function () {
    siteSettingsPage(User::factory()->admin()->create())
        ->assertSeeHtml('href="'.route('projects.arrange').'"')
        ->assertSee('data-test="cover-projects-note"', escape: false);
});

it('sends to "Orden de los asesores en el sitio" for the advisors page', function () {
    siteSettingsPage(User::factory()->admin()->create())
        ->assertSeeHtml('href="'.route('advisors.arrange').'"')
        ->assertSee('data-test="advisors-order-note"', escape: false);
});

describe('social networks', function () {
    it('saves the company\'s networks, and an empty one goes away', function () {
        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['linkedin_url' => 'https://www.linkedin.com/company/vieja-inventada']);

        siteSettingsPage(User::factory()->admin()->create())
            ->assertSet('linkedinUrl', 'https://www.linkedin.com/company/vieja-inventada')
            ->set('facebookUrl', ' https://www.facebook.com/tierras-inventadas ')
            ->set('instagramUrl', 'https://www.instagram.com/tierras.inventadas')
            ->set('tiktokUrl', 'https://www.tiktok.com/@tierras.inventadas')
            ->set('linkedinUrl', '')
            ->call('save')
            ->assertHasNoErrors();

        expect(storedSettings()->only(array_values(SiteSetting::SOCIAL_COLUMNS)))->toBe([
            'facebook_url' => 'https://www.facebook.com/tierras-inventadas',
            'instagram_url' => 'https://www.instagram.com/tierras.inventadas',
            'tiktok_url' => 'https://www.tiktok.com/@tierras.inventadas',
            'linkedin_url' => null,
        ]);
    });

    it('rejects an address that is not an https page of that network, without saving anything', function (string $property, string $value) {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('tradeName', 'Tierras Inventadas')
            ->set($property, $value)
            ->call('save')
            ->assertHasErrors($property);

        expect(storedSettings()->trade_name)->toBeNull();
    })->with([
        'http' => ['facebookUrl', 'http://www.facebook.com/tierras-inventadas'],
        'another domain' => ['instagramUrl', 'https://www.example.com/tierras.inventadas'],
        'another network' => ['tiktokUrl', 'https://www.instagram.com/tierras.inventadas'],
        'the home page of the network' => ['linkedinUrl', 'https://www.linkedin.com/'],
        'with a user' => ['facebookUrl', 'https://alguien@www.facebook.com/tierras-inventadas'],
        'with a port' => ['facebookUrl', 'https://www.facebook.com:8443/tierras-inventadas'],
        'a script' => ['facebookUrl', 'javascript:alert(1)'],
    ]);
});

describe('logo and icon', function () {
    beforeEach(function () {
        Storage::fake('public');
    });

    it('keeps the logo as a WebP with its transparency, and makes the favicons from it', function () {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('logo', UploadedFile::fake()->createWithContent('logo-de-la-marca.png', transparentPng(1600, 400)))
            ->call('saveLogo')
            ->assertReturned(['saved' => true, 'message' => null]);

        $settings = storedSettings();
        $logo = (string) Storage::disk('public')->get((string) $settings->logo_path);
        $icons = storedIcons((string) $settings->icon_token);

        expect($settings->logo_path)->toStartWith('site/logo-')->not->toContain('marca')
            ->and(getimagesizefromstring($logo))->toMatchArray([0 => 800, 1 => 200, 'mime' => 'image/webp'])
            ->and([$settings->logo_width, $settings->logo_height])->toBe([800, 200])
            ->and(cornerAlpha($logo))->toBe(127)
            ->and($settings->icon_is_custom)->toBeFalse();

        foreach ($icons as $size => $bytes) {
            expect(getimagesizefromstring($bytes))->toMatchArray([0 => $size, 1 => $size, 'mime' => 'image/png']);
        }

        // The home-screen icon is opaque white around the logo; the others keep the transparency.
        expect(cornerAlpha($icons[180]))->toBe(0)
            ->and(imagecolorat(imagecreatefromstring($icons[180]) ?: throw new RuntimeException, 0, 0) & 0xFFFFFF)->toBe(0xFFFFFF)
            ->and(cornerAlpha($icons[32]))->toBe(127);
    });

    it('accepts only PNG or WebP images within the weight limit', function (string $case) {
        app()->instance(UploadLimit::class, new UploadLimit('0', '0'));
        config(['media.logo.max_kilobytes' => 1024, 'livewire.temporary_file_upload.rules' => ['required', 'file']]);

        [$file, $message] = match ($case) {
            'JPEG' => [fakePhoto('logo.jpg', 400, 100), __('Only PNG or WebP images are accepted.')],
            'SVG' => [UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script><rect width="10" height="10"/></svg>'), __('Only PNG or WebP images are accepted.')],
            'text named .png' => [UploadedFile::fake()->createWithContent('logo.png', 'esto no es una imagen'), __('Only PNG or WebP images are accepted.')],
            'too heavy' => [UploadedFile::fake()->create('logo.png', 1025, 'image/png'), __('The image weighs more than :max.', ['max' => '1 MB'])],
        };

        siteSettingsPage(User::factory()->admin()->create())
            ->set('logo', $file)
            ->call('saveLogo')
            ->assertReturned(['saved' => false, 'message' => $message]);

        expect(storedSettings()->logo_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    })->with(['JPEG', 'SVG', 'text named .png', 'too heavy']);

    it('keeps no text metadata of the uploaded PNG', function () {
        $upload = pngWithText('GPS-INVENTADO-6.2518-75.5636');

        expect($upload)->toContain('GPS-INVENTADO');

        siteSettingsPage(User::factory()->admin()->create())
            ->set('logo', UploadedFile::fake()->createWithContent('logo.png', $upload))
            ->call('saveLogo')
            ->assertReturned(['saved' => true, 'message' => null]);

        foreach (Storage::disk('public')->allFiles() as $path) {
            expect((string) Storage::disk('public')->get($path))->not->toContain('GPS-INVENTADO');
        }

        expect(Storage::disk('public')->allFiles())->toHaveCount(5);
    });

    it('accepts no SVG as icon either', function () {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('icon', UploadedFile::fake()->createWithContent('icono.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script></svg>'))
            ->call('saveIcon')
            ->assertReturned(['saved' => false, 'message' => __('Only PNG or WebP images are accepted.')]);

        expect(storedSettings()->icon_token)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('keeps the logo for dark backgrounds like the logo, without making favicons', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());

        $page->set('darkLogo', UploadedFile::fake()->createWithContent('logo-claro-de-la-marca.png', transparentPng(1600, 400)))
            ->call('saveDarkLogo')
            ->assertReturned(['saved' => true, 'message' => null]);
        $first = storedSettings();
        $bytes = (string) Storage::disk('public')->get((string) $first->dark_logo_path);

        expect($first->dark_logo_path)->toStartWith('site/logo-dark-')->not->toContain('marca')
            ->and(getimagesizefromstring($bytes))->toMatchArray([0 => 800, 1 => 200, 'mime' => 'image/webp'])
            ->and([$first->dark_logo_width, $first->dark_logo_height])->toBe([800, 200])
            ->and(cornerAlpha($bytes))->toBe(127)
            ->and($first->icon_token)->toBeNull()
            ->and($first->logo_path)->toBeNull();

        $page->set('darkLogo', fakePhoto('otro.webp', 300, 100, 'webp'))->call('saveDarkLogo');

        expect(Storage::disk('public')->exists((string) $first->dark_logo_path))->toBeFalse()
            ->and(Storage::disk('public')->allFiles())->toHaveCount(1);

        $page->call('removeDarkLogo');

        expect(storedSettings()->only(['dark_logo_path', 'dark_logo_width', 'dark_logo_height']))->toBe([
            'dark_logo_path' => null, 'dark_logo_width' => null, 'dark_logo_height' => null,
        ])->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('accepts no SVG as logo for dark backgrounds', function () {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('darkLogo', UploadedFile::fake()->createWithContent('logo-claro.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><script>alert(1)</script></svg>'))
            ->call('saveDarkLogo')
            ->assertReturned(['saved' => false, 'message' => __('Only PNG or WebP images are accepted.')]);

        expect(storedSettings()->dark_logo_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('replaces the previous logo and the favicons made from it', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());
        $page->set('logo', fakePhoto('primero.png', 300, 100, 'png'))->call('saveLogo');
        $first = storedSettings();

        $page->set('logo', fakePhoto('segundo.webp', 300, 100, 'webp'))->call('saveLogo');
        $second = storedSettings();

        expect($second->logo_path)->not->toBe($first->logo_path)
            ->and($second->icon_token)->not->toBe($first->icon_token)
            ->and(Storage::disk('public')->exists((string) $first->logo_path))->toBeFalse()
            ->and(Storage::disk('public')->exists(SiteSetting::iconPath((string) $first->icon_token, 32)))->toBeFalse()
            ->and(Storage::disk('public')->allFiles())->toHaveCount(5);
    });

    it('makes the favicons from an uploaded icon, which a new logo does not replace', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());
        $page->set('logo', fakePhoto('logo.png', 300, 100, 'png'))->call('saveLogo');
        $fromLogo = (string) storedSettings()->icon_token;

        $page->set('icon', UploadedFile::fake()->createWithContent('icono.png', transparentPng(256, 256)))
            ->call('saveIcon')
            ->assertReturned(['saved' => true, 'message' => null]);
        $custom = storedSettings();

        expect($custom->icon_is_custom)->toBeTrue()
            ->and($custom->icon_token)->not->toBe($fromLogo)
            ->and(Storage::disk('public')->exists(SiteSetting::iconPath($fromLogo, 32)))->toBeFalse();

        $page->set('logo', fakePhoto('otro-logo.png', 300, 100, 'png'))->call('saveLogo');

        expect(storedSettings()->icon_token)->toBe($custom->icon_token);
    });

    it('goes back to the favicons of the logo when the icon is removed, or to the neutral ones without a logo', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());
        $page->set('icon', fakePhoto('icono.png', 64, 64, 'png'))->call('saveIcon');
        $customToken = (string) storedSettings()->icon_token;

        $page->call('removeIcon');

        expect(storedSettings()->icon_token)->toBeNull()
            ->and(storedSettings()->icon_is_custom)->toBeFalse()
            ->and(Storage::disk('public')->allFiles())->toBe([]);

        $page->set('logo', fakePhoto('logo.png', 300, 100, 'png'))->call('saveLogo');
        $page->set('icon', fakePhoto('icono.png', 64, 64, 'png'))->call('saveIcon');
        $page->call('removeIcon');
        $settings = storedSettings();

        expect($settings->icon_is_custom)->toBeFalse()
            ->and($settings->icon_token)->not->toBeNull()->not->toBe($customToken)
            ->and(storedIcons((string) $settings->icon_token))->toHaveCount(4)
            ->and(Storage::disk('public')->allFiles())->toHaveCount(5);
    });

    it('removes the logo and the favicons made from it, but keeps an uploaded icon', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());
        $page->set('logo', fakePhoto('logo.png', 300, 100, 'png'))->call('saveLogo');

        $page->call('removeLogo');

        expect(storedSettings()->only(['logo_path', 'logo_width', 'logo_height', 'icon_token']))->toBe([
            'logo_path' => null, 'logo_width' => null, 'logo_height' => null, 'icon_token' => null,
        ])->and(Storage::disk('public')->allFiles())->toBe([]);

        $page->set('logo', fakePhoto('logo.png', 300, 100, 'png'))->call('saveLogo');
        $page->set('icon', fakePhoto('icono.png', 64, 64, 'png'))->call('saveIcon');
        $iconToken = storedSettings()->icon_token;

        $page->call('removeLogo');

        expect(storedSettings()->icon_token)->toBe($iconToken)
            ->and(Storage::disk('public')->allFiles())->toHaveCount(4);
    });
});

describe('public contact', function () {
    it('saves the public phone, email, office address and opening hours, apart from the email for notices', function () {
        siteSettingsPage(User::factory()->admin()->create())
            ->assertSee('Correo para avisos (interno)')
            ->assertSee('Teléfono de contacto')
            ->set('publicPhone', '(601) 555-1234')
            ->set('publicEmail', ' Hola@Example.com ')
            ->set('officeAddress', 'Calle 1 # 2-3, Pueblo Inventado')
            ->set('openingHours', "Lunes a viernes, 8:00 a 17:00\r\nSábados, 8:00 a 12:00")
            ->set('contactEmail', 'avisos@example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('publicPhone', '+57 601 555 1234');

        expect(storedSettings()->only(['public_phone', 'public_email', 'office_address', 'opening_hours', 'contact_email']))->toBe([
            'public_phone' => '+576015551234',
            'public_email' => 'hola@example.com',
            'office_address' => 'Calle 1 # 2-3, Pueblo Inventado',
            'opening_hours' => "Lunes a viernes, 8:00 a 17:00\nSábados, 8:00 a 12:00",
            'contact_email' => 'avisos@example.com',
        ]);
    });

    it('takes a mobile as the public phone, and an empty field removes the detail', function () {
        SiteSetting::query()->whereKey(SiteSetting::ID)->update(['public_email' => 'viejo@example.com', 'office_address' => 'Dirección vieja', 'opening_hours' => 'Horario viejo']);

        siteSettingsPage(User::factory()->admin()->create())
            ->assertSet('officeAddress', 'Dirección vieja')
            ->set('publicPhone', '300 555 1234')
            ->set('publicEmail', '')
            ->set('officeAddress', ' ')
            ->set('openingHours', '')
            ->call('save')
            ->assertHasNoErrors();

        expect(storedSettings()->only(['public_phone', 'public_email', 'office_address', 'opening_hours']))->toBe([
            'public_phone' => '+573005551234',
            'public_email' => null,
            'office_address' => null,
            'opening_hours' => null,
        ]);
    });

    it('rejects invalid public details without saving anything', function (string $property, string $value) {
        siteSettingsPage(User::factory()->admin()->create())
            ->set('tradeName', 'Tierras Inventadas')
            ->set($property, $value)
            ->call('save')
            ->assertHasErrors($property);

        expect(storedSettings()->trade_name)->toBeNull();
    })->with([
        'phone too short' => ['publicPhone', '300 555'],
        'phone of another country' => ['publicPhone', '+1 305 555 1234'],
        'invalid email' => ['publicEmail', 'hola-en-ninguna-parte'],
        'address over 200 characters' => ['officeAddress', str_repeat('a', 201)],
        'address in two lines' => ['officeAddress', "Calle 1 # 2-3\nPueblo Inventado"],
        'hours over 200 characters' => ['openingHours', str_repeat('a', 201)],
    ]);

    it('accepts an address and hours of exactly 200 characters, accents included', function () {
        $address = str_repeat('á', 200);
        $hours = str_repeat('ñ', 100)."\n".str_repeat('é', 99);

        siteSettingsPage(User::factory()->admin()->create())
            ->set('officeAddress', $address)
            ->set('openingHours', $hours)
            ->call('save')
            ->assertHasNoErrors();

        expect(storedSettings()->office_address)->toBe($address)
            ->and(storedSettings()->opening_hours)->toBe($hours);
    });

    it('leaves the public details to administrators only', function () {
        $page = siteSettingsPage(User::factory()->admin()->create());
        $this->actingAs(User::factory()->editor()->create());

        $page->set('publicPhone', '300 555 1234')->set('publicEmail', 'hola@example.com')->call('save')->assertForbidden();

        expect(storedSettings()->public_phone)->toBeNull()
            ->and(storedSettings()->public_email)->toBeNull();
    });
});
