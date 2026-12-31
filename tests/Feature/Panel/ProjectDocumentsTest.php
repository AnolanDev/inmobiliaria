<?php

use App\Actions\Projects\SetProjectBrochure;
use App\Actions\Projects\SetProjectMasterplan;
use App\Models\Project;
use App\Models\User;
use App\Support\UploadLimit;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * A project's brochure (a PDF on the private disk) and masterplan (an image
 * processed like the photos). Administrators and editors upload and remove
 * them; advisors only see them.
 */

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
});

function documentsSection(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('projects.documents', ['project' => $project]);
}

/** A tiny, invented PDF: enough for its type to be recognized. */
function fakePdf(string $name = 'folleto.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n");
}

describe('brochure', function () {
    it('keeps the PDF on the private disk under a random name', function () {
        $project = Project::factory()->create();

        documentsSection(User::factory()->editor()->create(), $project)
            ->set('brochure', fakePdf())
            ->call('saveBrochure')
            ->assertReturned(['saved' => true, 'message' => null]);

        $project->refresh();

        expect($project->hasBrochure())->toBeTrue()
            ->and($project->brochure_path)->toStartWith('brochures/'.$project->id.'/')->not->toContain('folleto')
            ->and(Storage::disk('local')->exists((string) $project->brochure_path))->toBeTrue()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('rejects files that are not really PDF, whatever their name', function (UploadedFile $file) {
        $project = Project::factory()->create();

        documentsSection(User::factory()->editor()->create(), $project)
            ->set('brochure', $file)
            ->call('saveBrochure')
            ->assertReturned(['saved' => false, 'message' => __('Only PDF files are accepted.')]);

        expect($project->fresh()?->hasBrochure())->toBeFalse()
            ->and(Storage::disk('local')->allFiles('brochures'))->toBe([]);
    })->with([
        'text named .pdf' => fn () => UploadedFile::fake()->createWithContent('falso.pdf', 'esto no es un PDF'),
        'image named .pdf' => fn () => UploadedFile::fake()->createWithContent('foto.pdf', fakeImageBytes(20, 20)),
        'HTML starting like a PDF' => fn () => UploadedFile::fake()->createWithContent('pagina.pdf', '<html><script>alert(1)</script>%PDF-</html>'),
    ]);

    it('rejects a brochure over the limit', function () {
        config(['media.brochure.max_kilobytes' => 1]);
        $project = Project::factory()->create();

        documentsSection(User::factory()->editor()->create(), $project)
            ->set('brochure', UploadedFile::fake()->create('grande.pdf', 2, 'application/pdf'))
            ->call('saveBrochure')
            ->assertReturned(['saved' => false, 'message' => __('The brochure weighs more than :max.', ['max' => UploadLimit::label(1)])]);

        expect($project->fresh()?->hasBrochure())->toBeFalse();
    });

    it('replaces and removes the brochure with its file', function () {
        $project = Project::factory()->create();
        $section = documentsSection(User::factory()->editor()->create(), $project);

        $section->set('brochure', fakePdf())->call('saveBrochure');
        $first = (string) $project->fresh()?->brochure_path;
        $section->set('brochure', fakePdf('otro.pdf'))->call('saveBrochure');
        $second = (string) $project->fresh()?->brochure_path;

        expect($second)->not->toBe($first)
            ->and(Storage::disk('local')->allFiles('brochures'))->toBe([$second]);

        $section->call('removeBrochure');

        expect($project->fresh()?->hasBrochure())->toBeFalse()
            ->and(Storage::disk('local')->allFiles('brochures'))->toBe([]);
    });
});

describe('masterplan', function () {
    it('is called "Plano general" in the panel, also in its validation messages', function () {
        documentsSection(User::factory()->editor()->create(), Project::factory()->create())
            ->assertSeeText('Plano general')->assertSeeText('Agregar plano general')->assertSeeText('Este proyecto no tiene plano general.')
            ->assertDontSeeText('masterplan')->assertDontSeeText('Masterplan');

        expect(Validator::make(['masterplan' => null], ['masterplan' => 'required'])->errors()->first())->toContain('plano general');
    });

    it('keeps a WebP and a thumbnail without EXIF data', function () {
        $project = Project::factory()->create();
        $bytes = jpegWithExif('GPS-INVENTADO-4.5709-74.2973');

        documentsSection(User::factory()->editor()->create(), $project)
            ->set('masterplan', UploadedFile::fake()->createWithContent('plano.jpg', $bytes))
            ->call('saveMasterplan')
            ->assertReturned(['saved' => true, 'message' => null]);

        $project->refresh();
        $web = (string) Storage::disk('public')->get((string) $project->masterplan_path);

        expect(getimagesizefromstring($web)['mime'] ?? null)->toBe('image/webp')
            ->and($project->masterplan_width)->toBe(640)
            ->and($web)->not->toContain('GPS-INVENTADO')
            ->and((string) Storage::disk('public')->get((string) $project->masterplan_thumb_path))->not->toContain('GPS-INVENTADO');
    });

    it('rejects files that are not images', function () {
        $project = Project::factory()->create();

        documentsSection(User::factory()->editor()->create(), $project)
            ->set('masterplan', fakePdf('plano.jpg'))
            ->call('saveMasterplan')
            ->assertReturned(fn (array $result) => $result['saved'] === false && $result['message'] !== null);

        expect($project->fresh()?->masterplan_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('replaces and removes the masterplan with its files', function () {
        $project = Project::factory()->create();
        $section = documentsSection(User::factory()->editor()->create(), $project);

        $section->set('masterplan', fakePhoto('plano.jpg'))->call('saveMasterplan');
        $section->set('masterplan', fakePhoto('plano-2.png', 400, 300, 'png'))->call('saveMasterplan');

        expect(Storage::disk('public')->allFiles())->toHaveCount(2)
            ->and($project->fresh()?->masterplan_width)->toBe(400);

        $section->call('removeMasterplan');

        expect($project->fresh()?->masterplan_path)->toBeNull()
            ->and(Storage::disk('public')->allFiles())->toBe([]);
    });
});

it('forbids advisors every change', function (string $action) {
    $project = Project::factory()->create();

    documentsSection(User::factory()->advisor()->create(), $project)
        ->set('brochure', fakePdf())
        ->set('masterplan', fakePhoto('plano.jpg'))
        ->call($action)
        ->assertForbidden();

    expect($project->fresh()?->hasBrochure())->toBeFalse()
        ->and($project->fresh()?->masterplan_path)->toBeNull();
})->with(['saveBrochure', 'removeBrochure', 'saveMasterplan', 'removeMasterplan']);

it('deletes the new files when saving fails', function (string $action, Closure $file, string $disk) {
    // A project that is not in the table: the save fails after the file is stored.
    $missing = Project::factory()->make(['id' => 999_999_999]);

    expect(fn () => app($action)->handle($missing, $file()))->toThrow(ModelNotFoundException::class)
        ->and(Storage::disk($disk)->allFiles())->toBe([]);
})->with([
    'brochure' => [SetProjectBrochure::class, fn () => fakePdf(), 'local'],
    'masterplan' => [SetProjectMasterplan::class, fn () => fakePhoto('plano.jpg'), 'public'],
]);
