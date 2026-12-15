<?php

use App\Actions\Projects\SetProjectVideoLink;
use App\Enums\VideoSource;
use App\Enums\Zone;
use App\Models\Advisor;
use App\Models\Municipality;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;

/*
 * legacy:import (E7-2) against inmobiliaria_legacy_test: the previous
 * website's structure with invented data (tests/Fixtures/legacy/legacy.sql,
 * loaded by root; the application user can only read it), and its files
 * drawn here in a temporary folder.
 */

const LEGACY_TEST_DATABASE = 'inmobiliaria_legacy_test';

/** A small .mp4: an ftyp box is all FileType needs. */
const LEGACY_MP4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom\x00\x00\x00\x08free";

beforeEach(function () {
    $testConnection = config()->array('database.connections.mysql');

    config()->set('database.connections.legacy', [
        ...config()->array('database.connections.legacy'),
        'host' => $testConnection['host'],
        'port' => $testConnection['port'],
        'username' => $testConnection['username'],
        'password' => $testConnection['password'],
        'database' => LEGACY_TEST_DATABASE,
    ]);
    DB::purge('legacy');

    // Locally, until the owner loads it (docs/database-users.md), the tests
    // are skipped with a notice; in CI the database is always loaded.
    try {
        DB::connection('legacy')->getPdo();
    } catch (Throwable $exception) {
        if (getenv('CI') !== false) {
            throw $exception;
        }

        $this->markTestSkipped('inmobiliaria_legacy_test is not loaded or not readable (docs/database-users.md).');
    }

    // The database the connection really reached, never another one.
    if (preg_match('/_legacy_test$/', (string) DB::connection('legacy')->selectOne('SELECT DATABASE() AS name')->name) !== 1) {
        throw new RuntimeException('The legacy connection only points at a *_legacy_test database in the tests.');
    }

    $this->legacyRoot = sys_get_temp_dir().'/legacy-'.Str::random(12);
    $this->overridesRoot = $this->legacyRoot.'-overrides';
    File::ensureDirectoryExists($this->overridesRoot);

    $files = [
        'projects/101/portada.jpg' => fakeImageBytes(800, 600),
        'projects/101/portada-large.jpg' => fakeImageBytes(400, 300),
        'projects/101/lago-large.jpg' => fakeImageBytes(640, 480),
        // Too heavy for the limit set below: its "large" version is used.
        'projects/101/enorme.jpg' => fakeImageBytes(800, 600).str_repeat("\0", 60 * 1024),
        'projects/101/enorme-large.jpg' => fakeImageBytes(500, 375),
        'projects/101/recorrido.mp4' => LEGACY_MP4,
        'projects/102/fachada.jpg' => fakeImageBytes(800, 600, 'png'),
        // Over the video limit set below.
        'projects/102/recorrido.mp4' => LEGACY_MP4.str_repeat("\0", 8 * 1024),
        'projects/103/playa.jpg' => fakeImageBytes(800, 600),
        'agents/201/foto.jpg' => fakeImageBytes(900, 1200),
        'agents/202/foto.jpg' => fakeImageBytes(600, 600),
    ];

    foreach ($files as $path => $bytes) {
        File::ensureDirectoryExists(dirname($this->legacyRoot.'/'.$path));
        File::put($this->legacyRoot.'/'.$path, $bytes);
    }

    // A file next to the folder, which a reference with ".." would reach.
    File::put(dirname($this->legacyRoot).'/fuera.jpg', fakeImageBytes(100, 100));

    config()->set('legacy.storage_path', $this->legacyRoot);
    config()->set('legacy.video_overrides_path', $this->overridesRoot);
    config()->set('media.photos.max_kilobytes', 40);
    config()->set('media.video.max_kilobytes', 4);

    Storage::fake(config()->string('media.disk'));
});

afterEach(function () {
    if (! isset($this->legacyRoot)) {
        return;
    }

    File::deleteDirectory($this->legacyRoot);
    File::deleteDirectory($this->overridesRoot);
    File::delete(dirname($this->legacyRoot).'/fuera.jpg');
});

function importLegacy(array $options = []): PendingCommand
{
    return test()->artisan('legacy:import', $options);
}

/**
 * The report of a run, as printed.
 */
function legacyReport(array $options = []): string
{
    Artisan::call('legacy:import', $options);

    return Artisan::output();
}

function importedProject(int $legacyId): Project
{
    return Project::query()->where('legacy_id', $legacyId)->sole();
}

function importedAdvisor(int $legacyId): Advisor
{
    return Advisor::query()->where('legacy_id', $legacyId)->sole();
}

it('writes nothing in a dry run and reports what it would import', function () {
    $projects = Project::query()->count();
    $advisors = Advisor::query()->count();

    importLegacy(['--dry-run' => true])
        ->expectsOutputToContain('Prueba sin escribir nada. Asesores por importar: 3. Proyectos por importar: 3.')
        ->expectsOutputToContain('Parcelación Arrayanes Inventada (n.º 101)')
        ->expectsOutputToContain('Asesores (según sus inmuebles): Bernardo Inventado, Andrea Inventada.')
        ->assertSuccessful();

    expect(Project::query()->count())->toBe($projects)
        ->and(Advisor::query()->count())->toBe($advisors)
        ->and(Storage::disk(config()->string('media.disk'))->allFiles())->toBe([]);
});

it('reports the same in a dry run as in the import', function () {
    $withoutSummary = fn (string $report): string => Str::after(trim($report), "\n");

    $dryRun = legacyReport(['--dry-run' => true]);
    $import = legacyReport();

    expect($withoutSummary($dryRun))->toBe($withoutSummary($import))
        ->and($import)->toContain('Importado como borrador. Falta antes de publicar: Municipio, Valor de la separación');
});

it('imports the projects as drafts at the end of the manual order, in the previous order', function () {
    $last = (int) Project::query()->max('sort_order');

    importLegacy()->expectsOutputToContain('Asesores importados: 3. Proyectos importados: 3.')->assertSuccessful();

    $urban = importedProject(102);
    $rural = importedProject(101);
    $tourist = importedProject(103);

    expect([$urban->sort_order, $rural->sort_order, $tourist->sort_order])->toBe([$last + 1, $last + 2, $last + 3])
        ->and([$urban->zone, $rural->zone, $tourist->zone])->toBe([Zone::Urban, Zone::Rural, Zone::Tourist])
        ->and([$urban->published_at, $rural->published_at, $tourist->published_at])->toBe([null, null, null])
        ->and([$urban->featured_slot, $rural->featured_slot, $tourist->featured_slot])->toBe([null, null, null])
        ->and($rural->slug)->toBe('parcelacion-arrayanes-inventada')
        ->and(Project::query()->where('legacy_id', 104)->exists())->toBeFalse();
});

it('matches the municipality without accents, case or punctuation, within its department', function () {
    importLegacy()->expectsOutputToContain('Ningún municipio coincide con "Ciudad Inventada, Antioquia": elíjalo en el panel.')->assertSuccessful();

    $medellin = Municipality::query()->where('name', 'Medellín')->sole();
    $bogota = Municipality::query()->where('name', 'Bogotá, D.C.')->sole();

    expect(importedProject(101)->municipality_id)->toBe($medellin->id)
        ->and(importedProject(103)->municipality_id)->toBe($bogota->id)
        ->and(importedProject(102)->municipality_id)->toBeNull();
});

it('turns an HTML description into text, one line per paragraph, with its emojis', function () {
    importLegacy()->expectsOutputToContain('La descripción tenía HTML')->assertSuccessful();

    expect(importedProject(101)->description)->toBe("Lotes campestres con vista al valle & al río 🌄\nAgua y energía\nVías internas")
        ->and(importedProject(102)->description)->toBe("Primera línea del condominio\nSegunda línea del condominio");
});

it('reports damaged text, the status, the visibility and the number of properties', function () {
    $report = legacyReport();

    expect($report)
        ->toContain('Su nombre, descripción, municipio o departamento parecen dañados (caracteres equivocados): revíselos.')
        ->toContain('VENDIDO en la página anterior: entra como borrador.')
        ->toContain('Estado en la página anterior: Disponible.')
        ->toContain('Era público en la página anterior.')
        ->toContain('No era público en la página anterior.')
        ->toContain('Inmuebles en la página anterior: 4 (decía 6). No se importan: cargue los lotes por CSV.')
        ->toContain('Inmuebles en la página anterior: 2. No se importan: cargue los lotes por CSV.')
        ->not->toContain('Proyecto Borrado Inventado');
});

it('imports the cover first and the gallery once, falling back to the next size', function () {
    $report = legacyReport();
    $photos = importedProject(101)->photos()->get();

    expect($photos)->toHaveCount(3)
        ->and($photos->pluck('legacy_path')->all())->toBe(['projects/101/portada.jpg', 'projects/101/lago-large.jpg', 'projects/101/enorme-large.jpg'])
        ->and($photos->pluck('is_cover')->all())->toBe([true, false, false])
        ->and($photos->first()?->width)->toBe(800)
        ->and($report)
        ->toContain('Foto "projects/101/lago-large.jpg": se usa la versión "large".')
        ->toContain('Foto "projects/101/enorme.jpg": se usa la versión "large".')
        ->toContain('Foto "projects/101/no-existe.jpg": projects/101/no-existe.jpg no existe.')
        ->toContain('Foto "../../fuera.jpg": su ruta sale de la carpeta de la página anterior.');

    foreach ($photos as $photo) {
        Storage::disk(config()->string('media.disk'))->assertExists([$photo->path_web, $photo->path_thumb]);
    }
});

it('falls back to the next size of a photo with too many megapixels', function () {
    config()->set('media.photos.max_megapixels', 1);
    File::put($this->legacyRoot.'/agents/201/foto-thumb.jpg', fakeImageBytes(400, 500));

    importLegacy()->expectsOutputToContain('Foto: se usa la versión "thumbnail".')->assertSuccessful();

    expect(importedAdvisor(201)->photo_path)->not->toBeNull();
});

it('reads a plain path, one under /storage/ and a full URL', function () {
    importLegacy()->assertSuccessful();

    expect(importedProject(102)->cover?->legacy_path)->toBe('projects/102/fachada.jpg')
        ->and(importedProject(103)->cover?->legacy_path)->toBe('projects/103/playa.jpg');
});

it('prefers a video link over an .mp4 and reports the one left out', function () {
    importLegacy()
        ->expectsOutputToContain('Video "projects/101/recorrido.mp4": solo un video por proyecto; no se importa.')
        ->assertSuccessful();

    $project = importedProject(101);

    expect($project->video_source)->toBe(VideoSource::Link)
        ->and($project->video_provider)->toBe('youtube')
        ->and($project->video_external_id)->toBe('AbCdEfGhIjK');
});

it('leaves out an .mp4 over the limit and takes it from the overrides folder in the next run', function () {
    expect(legacyReport())->toMatch('/El video "projects\/102\/recorrido\.mp4" pesa .+ no se importa\. Comprímalo y déjelo en la carpeta de reemplazo con la misma ruta; la siguiente ejecución lo toma\./u');

    expect(importedProject(102)->video_source)->toBe(VideoSource::None);

    File::ensureDirectoryExists($this->overridesRoot.'/projects/102');
    File::put($this->overridesRoot.'/projects/102/recorrido.mp4', LEGACY_MP4);
    $projects = Project::query()->count();
    $advisors = Advisor::query()->count();
    $photos = DB::table('project_media')->count();

    importLegacy()
        ->expectsOutputToContain('Se importó su video pendiente: "projects/102/recorrido.mp4".')
        ->expectsOutputToContain('Asesores importados: 0. Proyectos importados: 0.')
        ->assertSuccessful();

    $project = importedProject(102);

    expect($project->video_source)->toBe(VideoSource::Upload)
        ->and($project->legacy_video_path)->toBe('projects/102/recorrido.mp4')
        ->and(Storage::disk(config()->string('media.disk'))->get((string) $project->video_path))->toBe(LEGACY_MP4)
        ->and(Project::query()->count())->toBe($projects)
        ->and(Advisor::query()->count())->toBe($advisors)
        ->and(DB::table('project_media')->count())->toBe($photos);
});

it('never brings back a video removed after the import', function () {
    File::ensureDirectoryExists($this->overridesRoot.'/projects/102');
    File::put($this->overridesRoot.'/projects/102/recorrido.mp4', LEGACY_MP4);
    importLegacy()->assertSuccessful();

    importedProject(102)->forceFill(['video_source' => VideoSource::None, 'video_path' => null])->save();
    importLegacy()->assertSuccessful();

    expect(importedProject(102)->video_source)->toBe(VideoSource::None);
});

it('imports only the active advisors, private, unauthorized and at the end of the order', function () {
    $last = (int) Advisor::query()->max('sort_order');

    importLegacy()
        ->expectsOutputToContain('Inactivo en la página anterior: no se importa.')
        ->expectsOutputToContain('No se importó: el nombre está vacío o tiene más de 150 caracteres. Cargue el perfil a mano.')
        ->assertSuccessful();

    $advisors = collect([202, 201, 205])->map(importedAdvisor(...));

    expect($advisors->pluck('sort_order')->all())->toBe([$last + 1, $last + 2, $last + 3])
        ->and($advisors->pluck('is_public')->unique()->all())->toBe([false])
        ->and($advisors->pluck('public_authorized_at')->filter()->all())->toBe([])
        ->and($advisors->pluck('featured_slot')->filter()->all())->toBe([])
        ->and($advisors->pluck('user_id')->filter()->all())->toBe([])
        ->and(Advisor::query()->whereIn('legacy_id', [203, 204])->exists())->toBeFalse();
});

it('keeps only valid contact data and reports the rest without the data', function () {
    $report = legacyReport();
    $mobile = importedAdvisor(201);
    $landline = importedAdvisor(202);

    expect($mobile->phone)->toBe('+573005550101')
        ->and($mobile->whatsapp)->toBe('+573005550101')
        ->and($mobile->email)->toBe('andrea.inventada@example.com')
        ->and($mobile->social_links)->toBe([
            'facebook' => 'https://www.facebook.com/andrea.inventada',
            'linkedin' => 'https://www.linkedin.com/in/andrea-inventada',
        ])
        ->and($landline->phone)->toBe('+576045550102')
        ->and($landline->whatsapp)->toBeNull()
        ->and($landline->email)->toBeNull()
        ->and(importedAdvisor(205)->phone)->toBeNull()
        ->and($report)
        ->toContain('El correo no es válido: no se importa.')
        ->toContain('El teléfono no es un número colombiano válido: no se importa.')
        ->toContain('La dirección de Instagram no es válida: no se importa.')
        ->toContain('Tenía biografía: no se importa.')
        ->toContain('Era visible en la página anterior: entra privado. Recoja la autorización firmada antes de hacerlo público.')
        ->not->toContain('555')
        ->not->toContain('example.com')
        ->not->toContain('no-es-un-correo')
        ->not->toContain('facebook.com')
        ->not->toContain('instagram.com')
        ->not->toContain('linkedin.com');
});

it('imports the advisor photo as a 4:5 portrait and reports a missing one', function () {
    importLegacy()
        ->expectsOutputToContain('Foto: agents/205/no-existe.jpg no existe.')
        ->assertSuccessful();

    $photo = (string) Storage::disk(config()->string('media.disk'))->get((string) importedAdvisor(201)->photo_path);

    expect(getimagesizefromstring($photo))->toMatchArray([0 => 800, 1 => 1000])
        ->and(importedAdvisor(202)->photo_path)->not->toBeNull()
        ->and(importedAdvisor(205)->photo_path)->toBeNull();
});

it('assigns the advisors of each project from its properties, in the advisors\' order', function () {
    importLegacy()->assertSuccessful();

    $advisorsOf = fn (int $legacyId): array => importedProject($legacyId)->advisors()->pluck('legacy_id')->all();

    // 201 has two properties in 101 (one assignment); 203 is inactive;
    // properties without a project or an advisor and the deleted project
    // 104 give nothing.
    expect($advisorsOf(101))->toBe([202, 201])
        ->and($advisorsOf(102))->toBe([202])
        ->and($advisorsOf(103))->toBe([205]);
});

it('rolls a failing project back with its new files and never reports the error message', function () {
    $this->mock(SetProjectVideoLink::class)->shouldReceive('handle')->andThrow(new RuntimeException('detalle-interno-del-error'));

    $report = legacyReport();

    expect(Project::query()->where('legacy_id', 101)->exists())->toBeFalse()
        ->and(importedProject(102)->photos()->count())->toBe(1)
        ->and($report)->toContain('No se importó por un error (RuntimeException).')
        ->not->toContain('detalle-interno-del-error')
        ->and(collect(Storage::disk(config()->string('media.disk'))->allFiles())
            ->reject(fn (string $path): bool => Str::startsWith($path, ['projects/'.importedProject(102)->id.'/', 'projects/'.importedProject(103)->id.'/', 'advisors/']))
            ->all())->toBe([]);
});

it('duplicates nothing in a second run', function () {
    importLegacy()->assertSuccessful();
    $projects = Project::query()->count();
    $advisors = Advisor::query()->count();
    $assignments = DB::table('advisor_project')->count();

    importLegacy()
        ->expectsOutputToContain('Ya estaba importado: no cambia nada.')
        ->expectsOutputToContain('Asesores importados: 0. Proyectos importados: 0.')
        ->assertSuccessful();

    expect(Project::query()->count())->toBe($projects)
        ->and(Advisor::query()->count())->toBe($advisors)
        ->and(DB::table('advisor_project')->count())->toBe($assignments);
});

it('assigns in a later run when projects and advisors were imported apart', function () {
    importLegacy(['--only' => 'advisors'])->assertSuccessful();
    expect(Project::query()->whereIn('legacy_id', [101, 102, 103])->exists())->toBeFalse();

    importLegacy(['--only' => 'projects'])->assertSuccessful();

    expect(importedProject(101)->advisors()->pluck('legacy_id')->all())->toBe([202, 201]);
});

it('reads the previous database only, through a read-only session', function () {
    expect(DB::connection('legacy')->selectOne('SELECT @@session.tx_read_only AS read_only')->read_only)->toBe(1)
        ->and(fn () => DB::connection('legacy')->table('blogs')->insert(['id' => 2, 'title' => 'Inventado']))
        ->toThrow(QueryException::class);
});

it('fails with a clear message without its settings', function (string $key) {
    config()->set($key, null);

    importLegacy()
        ->expectsOutputToContain('Configure LEGACY_DB_DATABASE (con su usuario de solo lectura) y LEGACY_STORAGE_PATH en el .env antes de importar.')
        ->assertFailed();
})->with(['database.connections.legacy.database', 'legacy.storage_path']);

it('leaves the site working without its settings', function () {
    config()->set('database.connections.legacy.database', null);
    config()->set('legacy.storage_path', null);
    DB::purge('legacy');

    $this->get(route('home'))->assertOk();
    $this->get(route('projects.catalog'))->assertOk();
});

it('rejects an unknown --only', function () {
    importLegacy(['--only' => 'units'])->assertExitCode(2);
});

it('answers at the old address of an imported draft', function () {
    importLegacy()->assertSuccessful();

    $this->get('/proyectos/101')->assertRedirect(route('projects.catalog'))->assertStatus(302);
});
