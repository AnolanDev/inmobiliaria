<?php

use App\Actions\Reservations\ReserveUnit;
use App\Enums\UnitType;
use App\Models\Municipality;
use App\Models\Project;
use App\Models\Reservation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\ConcurrencyTestCase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

// Database state: Tests\TestCase wraps every test in a transaction
// (DatabaseTransactions). The schema is migrated beforehand by the owner
// connection; never use RefreshDatabase or DatabaseMigrations here.
pest()->extend(TestCase::class)
    ->in('Feature');

pest()->extend(ConcurrencyTestCase::class)
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * An invented image of the given size, drawn with GD (plain colors, no
 * metadata). $format: jpeg, png, webp or gif.
 */
function fakePhoto(string $name, int $width = 800, int $height = 600, string $format = 'jpeg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, fakeImageBytes($width, $height, $format));
}

function fakeImageBytes(int $width, int $height, string $format = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, (int) imagecolorallocate($image, 34, 139, 34));

    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($image),
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        'gif' => imagegif($image),
    };

    return (string) ob_get_clean();
}

/**
 * A JPEG carrying an EXIF ImageDescription with $marker, built by hand:
 * APP1 "Exif" segment with a one-entry TIFF directory, right after SOI.
 */
function jpegWithExif(string $marker): string
{
    $text = $marker."\0";
    $tiff = 'II*'."\0".pack('V', 8)
        .pack('v', 1)
        .pack('vvVV', 0x010E, 2, strlen($text), 26)
        .pack('V', 0)
        .$text;
    $app1 = "Exif\0\0".$tiff;
    $jpeg = fakeImageBytes(640, 480);

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}

/*
| Reservations (invented data only)
*/

/**
 * An available unit of $ 120.000.000 (400 m² × $ 300.000) in a project with
 * complete sale terms: reservation $ 5.000.000, 30 %, 6 and 36 installments,
 * reservations of 8 days.
 *
 * @param  array<string, mixed>  $projectOverrides
 */
function reservableUnit(array $projectOverrides = []): Unit
{
    $project = Project::factory()->create(array_merge([
        'reservation_amount' => 5_000_000,
        'down_payment_percent' => 30,
        'down_payment_installments' => 6,
        'balance_installments' => 36,
        'reservation_days' => 8,
    ], $projectOverrides));

    return Unit::factory()->for($project)->create(['area_m2' => '400.00', 'price_per_m2' => 300_000]);
}

/**
 * An invented client whose payment was received today.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function reservationInput(array $overrides = []): array
{
    return array_merge([
        'client_name' => 'Cliente Inventado',
        'client_document_type' => 'cc',
        'client_document_number' => '1.020.304',
        'client_phone' => '300 111 2233',
        'client_email' => '',
        'client_consent' => true,
        'amount_received' => '5.000.000',
        'received_on' => now()->setTimezone('America/Bogota')->toDateString(),
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $overrides
 */
function reserve(Unit $unit, User $actor, array $overrides = []): Reservation
{
    return app(ReserveUnit::class)->handle($unit, reservationInput($overrides), $actor);
}

/**
 * The first message of a validation failure, or null if $action passes.
 */
function reservationError(Closure $action, string $key = 'unit'): ?string
{
    try {
        $action();
    } catch (ValidationException $exception) {
        return $exception->errors()[$key][0] ?? null;
    }

    return null;
}

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
|
| Published projects in the DIVIPOLA municipalities already loaded (Colombia
| stays the only country) and units with an exact price.
|
*/

function catalogMunicipality(int $offset = 0): Municipality
{
    return Municipality::query()->orderBy('id')->skip($offset)->firstOrFail();
}

/**
 * @param  array<string, mixed>  $attributes
 */
function catalogProject(array $attributes = []): Project
{
    return Project::factory()->published()->create([
        'municipality_id' => catalogMunicipality()->id,
        ...$attributes,
    ]);
}

/**
 * A unit priced exactly $millions million pesos (1.000 m² × the value per m²).
 */
function catalogUnit(Project $project, int $millions, UnitType $type = UnitType::Lot): Unit
{
    return Unit::factory()->for($project)->create([
        'type' => $type,
        'area_m2' => '1000.00',
        'price_per_m2' => $millions * 1_000,
    ]);
}
