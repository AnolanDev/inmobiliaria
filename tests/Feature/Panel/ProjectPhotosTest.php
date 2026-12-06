<?php

use App\Models\Project;
use App\Models\ProjectMedia;
use App\Models\User;
use App\Support\UploadLimit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

function gallery(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.gallery', ['project' => $project]);
}

function uploadPhoto(Testable $gallery, UploadedFile $file): Testable
{
    return $gallery->set('photo', $file)->call('savePhoto');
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

describe('uploading', function () {
    it('saves a web version and a thumbnail in WebP', function (string $format, string $name) {
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), fakePhoto($name, 2400, 1600, $format))
            ->assertReturned(['saved' => true, 'message' => null]);

        $photo = $project->photos()->sole();
        $disk = Storage::disk('public');

        expect($disk->exists($photo->path_web))->toBeTrue()
            ->and($disk->exists($photo->path_thumb))->toBeTrue()
            ->and(getimagesizefromstring((string) $disk->get($photo->path_web)))->toMatchArray([0 => 1920, 1 => 1280, 'mime' => 'image/webp'])
            ->and(getimagesizefromstring((string) $disk->get($photo->path_thumb)))->toMatchArray([0 => 480, 1 => 320, 'mime' => 'image/webp'])
            ->and([$photo->width, $photo->height])->toBe([1920, 1280])
            ->and($photo->alt)->toBe($project->name);
    })->with([
        'JPG' => ['jpeg', 'lote.jpg'],
        'PNG' => ['png', 'lote.png'],
        'WebP' => ['webp', 'lote.webp'],
    ]);

    it('never enlarges a small photo', function () {
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), fakePhoto('pequena.jpg', 300, 200));

        expect(getimagesizefromstring((string) Storage::disk('public')->get($project->photos()->sole()->path_web)))
            ->toMatchArray([0 => 300, 1 => 200]);
    });

    it('removes EXIF data, location included', function () {
        $project = Project::factory()->create();
        $bytes = jpegWithExif('GPS-INVENTADO-4.5709-74.2973');

        expect($bytes)->toContain('GPS-INVENTADO');

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), UploadedFile::fake()->createWithContent('con-exif.jpg', $bytes))
            ->assertReturned(['saved' => true, 'message' => null]);

        $photo = $project->photos()->sole();

        expect((string) Storage::disk('public')->get($photo->path_web))->not->toContain('GPS-INVENTADO')
            ->and((string) Storage::disk('public')->get($photo->path_thumb))->not->toContain('GPS-INVENTADO');
    });

    it('rejects files that are not JPG, PNG or WebP, whatever their name', function (UploadedFile $file, string $message) {
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), $file)
            ->assertReturned(['saved' => false, 'message' => $message]);

        expect($project->photos()->count())->toBe(0)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    })->with([
        'GIF' => fn () => [fakePhoto('animada.gif', 100, 100, 'gif'), __('Only JPG, PNG or WebP photos are accepted.')],
        'GIF named .jpg' => fn () => [fakePhoto('disfrazada.jpg', 100, 100, 'gif'), __('Only JPG, PNG or WebP photos are accepted.')],
        'text named .jpg' => fn () => [UploadedFile::fake()->createWithContent('texto.jpg', 'esto no es una foto'), __('Only JPG, PNG or WebP photos are accepted.')],
        'HEIC' => fn () => [
            UploadedFile::fake()->createWithContent('iphone.heic', "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00mif1heic\x00\x00\x00\x08free"),
            __('HEIC photos (iPhone) are not supported. Convert the photo to JPG and upload it again.'),
        ],
    ]);

    it('rejects a photo over the size limit', function () {
        app()->instance(UploadLimit::class, new UploadLimit('0', '0'));
        config(['media.photos.max_kilobytes' => 1024, 'livewire.temporary_file_upload.rules' => ['required', 'file']]);
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), UploadedFile::fake()->create('pesada.jpg', 1025, 'image/jpeg'))
            ->assertReturned(['saved' => false, 'message' => __('The photo weighs more than :max.', ['max' => '1 MB'])]);

        expect($project->photos()->count())->toBe(0);
    });

    it('takes the server limit when it is lower than the configured one', function () {
        app()->instance(UploadLimit::class, new UploadLimit('2M', '8M'));
        config(['media.photos.max_kilobytes' => 10240, 'livewire.temporary_file_upload.rules' => ['required', 'file']]);
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), UploadedFile::fake()->create('pesada.jpg', 2049, 'image/jpeg'))
            ->assertReturned(['saved' => false, 'message' => __('The photo weighs more than :max.', ['max' => '2 MB'])]);
    });

    it('rejects a photo over the megapixel limit', function () {
        config(['media.photos.max_megapixels' => 1]);
        $project = Project::factory()->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), fakePhoto('enorme.jpg', 1001, 1000))
            ->assertReturned(['saved' => false, 'message' => __('The photo has more than :max megapixels. Reduce its size and upload it again.', ['max' => 1])]);

        expect($project->photos()->count())->toBe(0);
    });

    it('saves the valid photos of a batch when one fails', function () {
        $project = Project::factory()->create();
        $gallery = gallery(User::factory()->editor()->create(), $project);

        uploadPhoto($gallery, fakePhoto('uno.jpg'))->assertReturned(['saved' => true, 'message' => null]);
        uploadPhoto($gallery, UploadedFile::fake()->createWithContent('dañada.jpg', 'no es una imagen'))
            ->assertReturned(['saved' => false, 'message' => __('Only JPG, PNG or WebP photos are accepted.')]);
        uploadPhoto($gallery, fakePhoto('tres.png', 800, 600, 'png'))->assertReturned(['saved' => true, 'message' => null]);

        expect($project->photos()->count())->toBe(2);
    });

    it('stops at the photo limit per project', function () {
        config(['media.photos.max_per_project' => 2]);
        $project = Project::factory()->create();
        ProjectMedia::factory()->count(2)->for($project)->create();

        uploadPhoto(gallery(User::factory()->editor()->create(), $project), fakePhoto('una-mas.jpg'))
            ->assertReturned(['saved' => false, 'message' => __('The project already has :max photos, the maximum.', ['max' => 2])]);

        expect($project->photos()->count())->toBe(2)
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });
});

describe('cover and order', function () {
    it('makes the first photo the cover, and only the first', function () {
        $project = Project::factory()->create();
        $gallery = gallery(User::factory()->editor()->create(), $project);

        uploadPhoto($gallery, fakePhoto('primera.jpg'));
        uploadPhoto($gallery, fakePhoto('segunda.jpg'));

        expect($project->photos()->pluck('is_cover')->all())->toBe([true, false]);
    });

    it('keeps a single cover when another photo becomes the cover', function () {
        $project = Project::factory()->create();
        $first = ProjectMedia::factory()->for($project)->cover()->create(['sort_order' => 1]);
        $second = ProjectMedia::factory()->for($project)->create(['sort_order' => 2]);

        gallery(User::factory()->editor()->create(), $project)->call('setCover', $second->id);

        expect($first->fresh()?->is_cover)->toBeFalse()
            ->and($second->fresh()?->is_cover)->toBeTrue()
            ->and($project->cover?->id)->toBe($second->id);
    });

    it('passes the cover to the next photo when the cover is deleted', function () {
        $project = Project::factory()->create();
        $cover = ProjectMedia::factory()->for($project)->cover()->create(['sort_order' => 1]);
        $next = ProjectMedia::factory()->for($project)->create(['sort_order' => 2]);

        gallery(User::factory()->editor()->create(), $project)->call('deletePhoto', $cover->id);

        expect(ProjectMedia::query()->find($cover->id))->toBeNull()
            ->and($next->fresh()?->is_cover)->toBeTrue();
    });

    it('deletes the photo files', function () {
        $project = Project::factory()->create();
        $gallery = gallery(User::factory()->editor()->create(), $project);
        uploadPhoto($gallery, fakePhoto('borrar.jpg'));
        $photo = $project->photos()->sole();

        $gallery->call('deletePhoto', $photo->id);

        expect(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('does not delete the last photo of a published project', function () {
        $project = Project::factory()->published()->create();
        $photo = $project->photos()->sole();

        gallery(User::factory()->editor()->create(), $project)->call('deletePhoto', $photo->id);

        expect($photo->fresh())->not->toBeNull();
    });

    it('saves the new order', function () {
        $project = Project::factory()->create();
        [$first, $second, $third] = ProjectMedia::factory()->count(3)->for($project)
            ->sequence(['sort_order' => 1], ['sort_order' => 2], ['sort_order' => 3])
            ->create();

        gallery(User::factory()->editor()->create(), $project)->call('movePhoto', $third->id, 0);

        expect($project->photos()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);
    });

    it('edits the photo description', function () {
        $project = Project::factory()->create();
        $photo = ProjectMedia::factory()->for($project)->create();

        gallery(User::factory()->editor()->create(), $project)
            ->call('editAlt', $photo->id)
            ->set('alt', 'Entrada principal con portería')
            ->call('saveAlt')
            ->assertHasNoErrors();

        expect($photo->fresh()?->alt)->toBe('Entrada principal con portería');
    });

    it('does not touch photos of another project', function (string $action, array $extra) {
        $project = Project::factory()->create();
        ProjectMedia::factory()->for($project)->create(['sort_order' => 1]);
        $foreign = ProjectMedia::factory()->cover()->create(['sort_order' => 5]);

        gallery(User::factory()->editor()->create(), $project)->call($action, $foreign->id, ...$extra)->assertNotFound();

        expect($foreign->fresh()?->is_cover)->toBeTrue()
            ->and($foreign->fresh()?->sort_order)->toBe(5);
    })->with([
        'cover' => ['setCover', []],
        'delete' => ['deletePhoto', []],
        'description' => ['editAlt', []],
        'order' => ['movePhoto', [0]],
    ]);
});

describe('permissions', function () {
    it('lets advisors see the gallery without changing it', function () {
        $project = Project::factory()->create();
        ProjectMedia::factory()->for($project)->cover()->create();

        gallery(User::factory()->advisor()->create(), $project)
            ->assertOk()
            ->assertSee(__('Cover'))
            ->assertDontSee('data-test="photo-input"', escape: false)
            ->assertDontSee(__('Use as cover'));
    });

    it('forbids advisors every change', function (string $action, array $parameters) {
        $project = Project::factory()->create();
        $photo = ProjectMedia::factory()->for($project)->create();
        $parameters = array_map(fn (mixed $value) => $value === 'PHOTO' ? $photo->id : $value, $parameters);

        gallery(User::factory()->advisor()->create(), $project)
            ->call($action, ...$parameters)
            ->assertForbidden();

        expect($photo->fresh())->not->toBeNull()
            ->and($photo->fresh()?->is_cover)->toBeFalse();
    })->with([
        'upload' => ['savePhoto', []],
        'cover' => ['setCover', ['PHOTO']],
        'order' => ['movePhoto', ['PHOTO', 0]],
        'description' => ['editAlt', ['PHOTO']],
        'save description' => ['saveAlt', []],
        'delete' => ['deletePhoto', ['PHOTO']],
    ]);
});
