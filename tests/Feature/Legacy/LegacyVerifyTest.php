<?php

use App\Models\Advisor;
use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Tests\LegacyFixture;

/*
 * legacy:verify (E8b), after a real legacy:import of the invented previous
 * website (Tests\LegacyFixture). That database is read-only, so each
 * difference is made in the new one.
 */

beforeEach(function () {
    $this->legacy = LegacyFixture::create();
});

afterEach(function () {
    if (isset($this->legacy)) {
        $this->legacy->delete();
    }
});

/**
 * @return array{int, string} exit code and output
 */
function verifyLegacy(): array
{
    $exitCode = Artisan::call('legacy:verify');

    return [$exitCode, Artisan::output()];
}

function verifiedProject(int $legacyId): Project
{
    return Project::query()->where('legacy_id', $legacyId)->sole();
}

function verifiedAdvisor(int $legacyId): Advisor
{
    return Advisor::query()->where('legacy_id', $legacyId)->sole();
}

it('finds no differences right after the import, also with photos taken from another size', function () {
    Artisan::call('legacy:import');

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(0)
        ->and(ProjectMedia::query()->where('legacy_path', 'projects/101/enorme-large.jpg')->exists())->toBeTrue()
        ->and($output)
        ->toContain('Solo vale justo después de la importación, antes de asignar asesores o editar nada en el panel')
        ->toContain('Proyectos: 3 → 3')
        ->toContain('Asesores activos: 4 → 3')
        ->toContain('Fotos: 7 → 5')
        ->toContain('Proyectos con video: 2 → 1')
        ->toContain('Asignaciones: 6 → 4')
        ->toContain('0 diferencias.');
});

it('explains what the import left out, without counting it as a difference', function () {
    Artisan::call('legacy:import');

    [, $output] = verifyLegacy();

    expect($output)
        ->toContain('Proyecto n.º 101: tiene 3 de sus 5 fotos.')
        ->toContain('Proyecto n.º 102: tenía video y ahora no tiene.')
        ->toContain('Asesor n.º 204: no se importó, su nombre está vacío o es demasiado largo.')
        ->toContain('Proyecto n.º 101 y asesor n.º 203: sin asignar, el asesor estaba inactivo en la página anterior.')
        ->toContain('Proyecto n.º 104 y asesor n.º 201: sin asignar, el proyecto estaba borrado en la página anterior.');
});

it('detects a photo of another project', function () {
    Artisan::call('legacy:import');
    $photo = verifiedProject(102)->photos()->sole();
    $photo->forceFill(['legacy_path' => 'projects/103/playa.jpg'])->save();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain("Proyecto n.º 102: la foto con id {$photo->id} es del proyecto n.º 103.")
        ->toContain('1 diferencia.');
});

it('detects a photo that is in no project, and one in a project that was not imported', function () {
    Artisan::call('legacy:import');
    $unknown = verifiedProject(102)->photos()->sole();
    $unknown->forceFill(['legacy_path' => 'projects/102/otra.jpg'])->save();
    $misplaced = verifiedProject(103)->photos()->sole();
    $misplaced->forceFill(['project_id' => Project::factory()->create()->id])->save();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain("Proyecto n.º 102: la foto con id {$unknown->id} no está en ningún proyecto de la página anterior.")
        ->toContain("Foto con id {$misplaced->id}: viene de la página anterior, pero su proyecto no se importó de allí.")
        ->toContain('2 diferencias.');
});

it('detects an image imported twice, also from two of its sizes', function () {
    Artisan::call('legacy:import');
    $repeated = ProjectMedia::factory()->for(verifiedProject(101))->create([
        'is_cover' => false,
        'sort_order' => 9,
        'legacy_path' => 'projects/101/portada-large.jpg',
    ]);
    // 102 had one photo and now has two: more than expected is not "missing photos".
    ProjectMedia::factory()->for(verifiedProject(102))->create([
        'is_cover' => false,
        'sort_order' => 9,
        'legacy_path' => 'projects/102/fachada.jpg',
    ]);

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain("Proyecto n.º 101: la foto con id {$repeated->id} está repetida.")
        ->not->toContain('Proyecto n.º 102: tiene')
        ->toContain('2 diferencias.');
});

it('compares each name with the record of the same number', function () {
    Artisan::call('legacy:import');
    $names = [verifiedProject(101)->name, verifiedProject(102)->name];
    verifiedProject(101)->forceFill(['name' => $names[1]])->save();
    verifiedProject(102)->forceFill(['name' => $names[0]])->save();
    verifiedAdvisor(201)->forceFill(['name' => 'Otro Nombre Inventado'])->save();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain('Proyecto n.º 101: su nombre no es el de la página anterior.')
        ->toContain('Proyecto n.º 102: su nombre no es el de la página anterior.')
        ->toContain('Asesor n.º 201: su nombre no es el de la página anterior.')
        ->toContain('3 diferencias.');
});

it('detects records that should not have been imported', function (int $project, int $advisor, string $projectText, string $advisorText) {
    Artisan::call('legacy:import');
    verifiedProject(103)->forceFill(['legacy_id' => $project])->save();
    verifiedAdvisor(205)->forceFill(['legacy_id' => $advisor])->save();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain("Proyecto n.º {$project}: {$projectText}")
        ->toContain("Asesor n.º {$advisor}: {$advisorText}")
        ->toContain('Proyecto n.º 103: no se importó.')
        ->toContain('Asesor n.º 205: no se importó.');
})->with([
    'deleted and inactive' => [104, 203, 'importado, pero estaba borrado en la página anterior.', 'importado, pero estaba inactivo en la página anterior.'],
    'unknown numbers' => [999, 998, 'no existe en la página anterior.', 'no existe en la página anterior.'],
]);

it('accepts a video from its own project only', function () {
    File::ensureDirectoryExists($this->legacy->overridesRoot.'/projects/102');
    File::put($this->legacy->overridesRoot.'/projects/102/recorrido.mp4', LegacyFixture::MP4);
    Artisan::call('legacy:import');

    [$exitCode] = verifyLegacy();
    expect($exitCode)->toBe(0);

    verifiedProject(102)->forceFill(['legacy_video_path' => 'projects/101/recorrido.mp4'])->save();
    verifiedProject(101)->forceFill(['video_external_id' => 'ZZZZZZZZZZZ'])->save();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain('Proyecto n.º 102: su archivo de video no es uno de los que tenía en la página anterior.')
        ->toContain('Proyecto n.º 101: su enlace de video no es uno de los que tenía en la página anterior.')
        ->toContain('2 diferencias.');
});

it('detects an assignment without a property in common, and one that is missing', function () {
    Artisan::call('legacy:import');
    verifiedProject(103)->advisors()->attach(verifiedAdvisor(201)->id, ['sort_order' => 9]);
    verifiedProject(101)->advisors()->detach(verifiedAdvisor(202)->id);

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain('Proyecto n.º 103 y asesor n.º 201: asignados, pero sin ningún inmueble en común en la página anterior.')
        ->toContain('Proyecto n.º 101 y asesor n.º 202: los dos se importaron, pero no están asignados.')
        ->toContain('2 diferencias.');
});

it('reports the projects that were not imported', function () {
    Artisan::call('legacy:import', ['--only' => 'advisors']);

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(1)
        ->and($output)
        ->toContain('Proyectos: 3 → 0')
        ->toContain('Proyecto n.º 101: no se importó.')
        ->toContain('Proyecto n.º 102 y asesor n.º 202: sin asignar, el proyecto no se importó.')
        ->toContain('3 diferencias.');
});

it('leaves out what was added in the panel', function () {
    Artisan::call('legacy:import');
    $project = verifiedProject(101);
    $project->advisors()->attach(Advisor::factory()->create()->id, ['sort_order' => 9]);
    ProjectMedia::factory()->for($project)->create(['is_cover' => false, 'sort_order' => 9]);
    Project::factory()->create();

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(0)
        ->and($output)
        ->toContain('Asignaciones sin comparar, porque el proyecto o el asesor se creó en el panel: 1.')
        ->toContain('0 diferencias.');
});

it('shows no names, contact data or paths', function () {
    Artisan::call('legacy:import');
    verifiedProject(102)->photos()->sole()->forceFill(['legacy_path' => 'projects/103/playa.jpg'])->save();
    verifiedAdvisor(201)->forceFill(['name' => 'Otro Nombre'])->save();

    [, $output] = verifyLegacy();

    expect($output)
        ->not->toContain('Inventad')
        ->not->toContain('Otro Nombre')
        ->not->toContain('projects/')
        ->not->toContain('.jpg')
        ->not->toContain('@')
        ->not->toContain('http')
        ->not->toMatch('/\d{7}/');
});

it('only reads, in both databases', function () {
    Artisan::call('legacy:import');
    $statements = [];
    DB::listen(function (QueryExecuted $query) use (&$statements): void {
        $statements[$query->connectionName][] = strtolower(strtok(ltrim($query->sql), ' '));
    });

    verifyLegacy();

    expect(array_keys($statements))->toEqualCanonicalizing(['legacy', config('database.default')])
        ->and(array_unique(array_merge(...array_values($statements))))->toBe(['select']);
});

it('says so when the previous database is not configured', function () {
    config()->set('database.connections.legacy.database', null);

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(2)
        ->and($output)->toContain('Configure LEGACY_DB_DATABASE');
});

it('hides the details of a database error', function () {
    Exceptions::fake();
    config()->set('database.connections.legacy.database', 'base_que_no_existe');
    DB::purge('legacy');

    [$exitCode, $output] = verifyLegacy();

    expect($exitCode)->toBe(2)
        ->and($output)
        ->toContain('No se pudo hacer la comparación (QueryException')
        ->not->toContain('base_que_no_existe')
        ->not->toContain('0 diferencias');
    Exceptions::assertReportedCount(1);
});
