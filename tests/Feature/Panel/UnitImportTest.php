<?php

use App\Enums\UnitStatus;
use App\Enums\UnitType;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitEvent;
use App\Models\UnitPriceChange;
use App\Models\User;
use App\Support\UnitCsvReader;
use App\Support\UnitCsvTemplate;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
 * Bulk load of units from a CSV. Only invented codes, areas and values.
 */

function importPage(User $actor, Project $project): Testable
{
    return Livewire::actingAs($actor)->test('pages::panel.units.import', ['project' => $project]);
}

function csvFile(string $content, string $name = 'unidades.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

/**
 * @param  list<string>  $rows
 */
function csvWith(array $rows, string $header = 'code;type;area_m2;price_per_m2;status;description'): string
{
    return implode("\r\n", [$header, ...$rows])."\r\n";
}

function importProject(?int $reference = 350_000): Project
{
    return Project::factory()->create(['reference_price_per_m2' => $reference]);
}

describe('preview and load', function () {
    it('previews the units, their prices and the totals, then creates them all', function () {
        $admin = User::factory()->admin()->create();
        $project = importProject(350_000);
        $content = csvWith([
            'A-01;lote;212,35;;disponible;Lote esquinero con vista al lago',
            'A-02;Lote;180;420.000;;',
            'B-01;casa;96,5;1200000;bloqueado;Casa modelo',
        ]);

        $page = importPage($admin, $project)
            ->set('file', csvFile($content))
            ->assertHasNoErrors()
            ->assertSet('preview.count', 3)
            ->assertSet('preview.total', 74_323_000 + 75_600_000 + 115_800_000)
            ->assertSet('preview.error_count', 0)
            ->assertSee('74.323.000')
            ->assertSee('265.723.000')
            ->assertSeeHtml('data-test="confirm-import-button"');

        expect($project->units()->count())->toBe(0);

        $page->call('import')->assertHasNoErrors()->assertRedirect(route('units.index', $project));

        $units = $project->units()->orderBy('code')->get()->keyBy('code');

        expect($units->keys()->all())->toBe(['A-01', 'A-02', 'B-01'])
            ->and($units['A-01']->price)->toBe(74_323_000)
            ->and($units['A-01']->price_per_m2_is_custom)->toBeFalse()
            ->and($units['A-01']->description)->toBe('Lote esquinero con vista al lago')
            ->and($units['A-02']->price_per_m2)->toBe(420_000)
            ->and($units['A-02']->price_per_m2_is_custom)->toBeTrue()
            ->and($units['A-02']->status)->toBe(UnitStatus::Available)
            ->and($units['B-01']->type)->toBe(UnitType::House)
            ->and($units['B-01']->status)->toBe(UnitStatus::Blocked)
            ->and($units['B-01']->area_m2)->toBe('96.50')
            ->and(UnitEvent::query()->whereIn('unit_id', $units->pluck('id'))->pluck('note')->unique()->all())->toBe([__('CSV bulk load')])
            ->and(UnitPriceChange::query()->whereIn('unit_id', $units->pluck('id'))->pluck('source')->unique()->all())->toBe([UnitPriceChange::SOURCE_CSV_IMPORT])
            ->and(UnitEvent::query()->whereIn('unit_id', $units->pluck('id'))->pluck('user_id')->unique()->all())->toBe([$admin->id]);
    });

    it('creates nothing when any row has an error, and says which', function () {
        $project = importProject();
        $content = csvWith([
            'A-01;lote;212,35;;;',
            'A-02;bodega;180;;;',
            'A-03;lote;1.250,5;;;',
            'A-04;lote;100;;vendido;',
        ]);

        $page = importPage(User::factory()->admin()->create(), $project)
            ->set('file', csvFile($content))
            ->assertSet('preview.error_count', 3)
            ->assertSee(__('Write the type as lote, casa or apartamento.'))
            ->assertSee(__('Write the area in m² with up to two decimals and no thousands separator, for example 212,35.'))
            ->assertSee(__('Write the status as disponible or bloqueado, or leave it empty.'))
            ->assertDontSeeHtml('data-test="confirm-import-button"');

        $page->call('import')->assertHasErrors(['file']);

        expect($project->units()->count())->toBe(0);
    });

    it('reads the file again when confirming', function () {
        $project = importProject();
        $page = importPage(User::factory()->admin()->create(), $project)
            ->set('file', csvFile(csvWith(['A-01;lote;100;;;'])))
            ->assertSet('preview.error_count', 0);

        // Someone creates the same code between the preview and the confirmation.
        Unit::factory()->for($project)->create(['code' => 'A-01']);

        $page->call('import')->assertHasErrors(['file']);

        expect($project->units()->count())->toBe(1);
    });

    it('refuses repeated codes, in the file or in the project, regardless of case', function () {
        $project = importProject();
        Unit::factory()->for($project)->create(['code' => 'A-01']);

        importPage(User::factory()->admin()->create(), $project)
            ->set('file', csvFile(csvWith(['a-01;lote;100;;;', 'B-01;lote;100;;;', 'b-01;lote;120;;;'])))
            ->assertSet('preview.error_count', 2)
            ->assertSee(__('The project already has a unit with that code.'))
            ->assertSee(__('The code is repeated in row :line.', ['line' => 3]));
    });

    it('accepts types and statuses in Spanish or as stored', function () {
        $project = importProject();

        importPage(User::factory()->admin()->create(), $project)
            ->set('file', csvFile(csvWith(['A-01;apartment;100;;available;', 'A-02;APTO;100;;Blocked;', 'A-03;Casa;100;;BLOQUEADA;'])))
            ->assertSet('preview.error_count', 0)
            ->call('import')
            ->assertHasNoErrors();

        $units = $project->units()->orderBy('code')->get();

        expect($units->map(fn (Unit $unit) => [$unit->type, $unit->status])->all())->toBe([
            [UnitType::Apartment, UnitStatus::Available],
            [UnitType::Apartment, UnitStatus::Blocked],
            [UnitType::House, UnitStatus::Blocked],
        ]);
    });

    it('asks for a value per m² when the project has no reference', function () {
        importPage(User::factory()->admin()->create(), importProject(null))
            ->set('file', csvFile(csvWith(['A-01;lote;100;;;', 'A-02;lote;100;300.000;;'])))
            ->assertSet('preview.error_count', 1)
            ->assertSee(__('The project has no reference value per m²: write a value for this unit.'));
    });

    it('accepts up to 1.000 units and refuses 1.001', function (int $rows, bool $accepted) {
        $lines = [];

        for ($number = 1; $number <= $rows; $number++) {
            $lines[] = "L-{$number};lote;100;;;";
        }

        $project = importProject(350_000);
        $page = importPage(User::factory()->admin()->create(), $project)->set('file', csvFile(csvWith($lines)));

        if ($accepted) {
            $page->assertSet('preview.count', 1000)
                ->assertSet('preview.total', 1000 * 35_000_000)
                ->assertSee(__('Page :page of :last', ['page' => 1, 'last' => 20]))
                ->call('showPreviewPage', 20)
                ->assertSee('L-1000')
                ->call('import')
                ->assertHasNoErrors();

            expect($project->units()->count())->toBe(1000);
        } else {
            $page->assertSet('preview.error', __('The file has more than :max units. Split it into several files.', ['max' => '1.000']))
                ->call('import')
                ->assertHasErrors(['file']);

            expect($project->units()->count())->toBe(0);
        }
    })->with([
        '1.000 rows' => [1000, true],
        '1.001 rows' => [1001, false],
    ]);

    it('refuses files over 1 MB', function () {
        importPage(User::factory()->admin()->create(), importProject())
            ->set('file', UploadedFile::fake()->create('unidades.csv', 1025, 'text/csv'))
            ->assertHasErrors(['file' => __('The file must weigh at most 1 MB.')]);
    });

    it('refuses files that are not CSV', function () {
        importPage(User::factory()->admin()->create(), importProject())
            ->set('file', csvFile('code;type;area_m2', 'unidades.xlsx'))
            ->assertHasErrors(['file' => __('Choose a .csv file.')]);
    });
});

describe('file formats', function () {
    it('reads what Excel and other tools write', function (string $content) {
        $project = importProject(350_000);

        importPage(User::factory()->admin()->create(), $project)
            ->set('file', csvFile($content))
            ->assertSet('preview.error', null)
            ->assertSet('preview.error_count', 0)
            ->assertSet('preview.count', 2)
            ->call('import')
            ->assertHasNoErrors();

        $units = $project->units()->orderBy('code')->get();

        expect($units->pluck('code')->all())->toBe(['A-01', 'A-02'])
            ->and($units->pluck('price')->all())->toBe([74_323_000, 63_000_000])
            ->and($units[0]->description)->toBe('Lote señalado, al lado del río');
    })->with([
        'UTF-8 with BOM and ";"' => ["\xEF\xBB\xBF".csvWith(['A-01;lote;212,35;;;Lote señalado, al lado del río', 'A-02;lote;180;;;'])],
        'UTF-8 without BOM and ","' => [csvWith(['A-01,lote,"212,35",,,"Lote señalado, al lado del río"', 'A-02,lote,180,,,'], 'code,type,area_m2,price_per_m2,status,description')],
        'Windows-1252 from Excel' => [mb_convert_encoding(csvWith(['A-01;lote;212,35;;;Lote señalado, al lado del río', 'A-02;lote;180;;;']), 'Windows-1252', 'UTF-8')],
        'Unix line breaks and comment rows' => ["# Plantilla\ncode;type;area_m2;description\n# ejemplo\nA-01;lote;212,35;Lote señalado, al lado del río\n\nA-02;lote;180;\n"],
        'only the required columns, in another order, with capitals' => ["AREA_M2;Code;TYPE;description\n212,35;A-01;lote;\"Lote señalado, al lado del río\"\n180;A-02;LOTE;\n"],
    ]);

    it('refuses files with wrong columns', function (string $content, string $error) {
        importPage(User::factory()->admin()->create(), importProject())
            ->set('file', csvFile($content))
            ->assertSet('preview.error', $error)
            ->assertSeeHtml('data-test="file-error"');
    })->with([
        'a required column missing' => [csvWith(['A-01;lote'], 'code;type'), 'La primera fila debe nombrar las columnas. Faltan: area_m2.'],
        'an unknown column' => [csvWith(['A-01;lote;100;74000000'], 'code;type;area_m2;price'), 'Columnas desconocidas: price. Use la plantilla.'],
        'a repeated column' => [csvWith(['A-01;lote;100;100'], 'code;type;area_m2;area_m2'), 'Una columna aparece dos veces en la primera fila.'],
        'only the header' => [csvWith([]), 'El archivo no tiene unidades, solo el encabezado.'],
        'empty' => ['', 'El archivo está vacío.'],
    ]);

    it('offers a template that loads as is', function () {
        $project = importProject(350_000);
        $page = importPage(User::factory()->admin()->create(), $project);

        $page->call('downloadTemplate')->assertFileDownloaded('plantilla-unidades.csv');

        $page->set('file', csvFile(UnitCsvTemplate::contents()))
            ->assertSet('preview.error_count', 0)
            ->assertSet('preview.count', 3)
            ->call('import')
            ->assertHasNoErrors();

        expect($project->units()->count())->toBe(3);
    });

    it('counts rows as the spreadsheet shows them', function () {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, "# comentario\ncode;type;area_m2\n\nA-01;lote;100\n\"A-02\";lote;\"1\n2\"\n");

        $file = (new UnitCsvReader)->read($path);
        unlink($path);

        expect(array_column($file['rows'], 'line'))->toBe([4, 5]);
    });
});

describe('access', function () {
    it('is only for administrators', function (string $role) {
        $project = importProject();
        $user = User::factory()->{$role}()->create();

        importPage($user, $project)->assertForbidden();

        $this->actingAs($user)->get(route('units.import', $project))->assertForbidden();
    })->with(['editor', 'advisor']);
});
