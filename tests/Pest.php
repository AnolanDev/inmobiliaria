<?php

use Illuminate\Http\UploadedFile;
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
