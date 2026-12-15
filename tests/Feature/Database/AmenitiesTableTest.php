<?php

use App\Enums\AmenityIcon;
use App\Models\Amenity;
use App\Models\Project;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
 * The amenities tables, protected even from writes that skip the
 * application, and the starting catalog loaded by migration.
 */

it('loads the generic starting catalog in its order, each with an icon of the curated list', function () {
    $names = [
        'Piscina', 'Zona BBQ', 'Parque infantil', 'Gimnasio', 'Admite mascotas', 'Zonas verdes', 'Lago de pesca',
        'Cancha', 'Salón social', 'Cerca al mar', 'Vías internas', 'Agua potable', 'Energía eléctrica',
        'Portería / vigilancia', 'Senderos',
    ];
    $starting = DB::table('amenities')->whereIn('name', $names)->orderBy('sort_order')->get();

    expect($starting->pluck('name')->all())->toBe($names)
        ->and($starting->every(fn (object $row): bool => AmenityIcon::tryFrom($row->icon) !== null))->toBeTrue()
        ->and($starting->every(fn (object $row): bool => (bool) $row->is_active))->toBeTrue();
});

it('has a Lucide file for every curated icon, none replacing a Flux icon', function (AmenityIcon $icon) {
    expect(resource_path('views/flux/icon/'.$icon->value.'.blade.php'))->toBeFile()
        ->and(base_path('vendor/livewire/flux/stubs/resources/views/flux/icon/'.$icon->value.'.blade.php'))->not->toBeFile();
})->with(AmenityIcon::cases());

it('refuses two amenities with the same name, regardless of case', function () {
    Amenity::factory()->create(['name' => 'Mirador']);

    expect(fn () => Amenity::factory()->create(['name' => 'MIRADOR']))->toThrow(UniqueConstraintViolationException::class);
});

it('refuses an empty name or icon', function (array $row, string $constraint) {
    expect(fn () => DB::table('amenities')->insert($row))
        ->toThrow(QueryException::class, "CONSTRAINT `{$constraint}` failed");
})->with([
    'name' => [['name' => '', 'icon' => 'fish'], 'amenities_name_present'],
    'icon' => [['name' => 'Mirador de prueba', 'icon' => ''], 'amenities_icon_present'],
]);

it('accepts only known statuses in a project', function () {
    $project = Project::factory()->create();
    $amenity = Amenity::factory()->create();

    expect(fn () => DB::table('amenity_project')->insert(['project_id' => $project->id, 'amenity_id' => $amenity->id, 'status' => 'rumored']))
        ->toThrow(QueryException::class, 'CONSTRAINT `amenity_project_status_valid` failed');

    DB::table('amenity_project')->insert(['project_id' => $project->id, 'amenity_id' => $amenity->id, 'status' => 'planned']);
    expect(DB::table('amenity_project')->count())->toBe(1);
});

it('refuses the same amenity twice in a project', function () {
    $project = Project::factory()->create();
    $amenity = Amenity::factory()->create();
    DB::table('amenity_project')->insert(['project_id' => $project->id, 'amenity_id' => $amenity->id, 'status' => 'ready']);

    expect(fn () => DB::table('amenity_project')->insert(['project_id' => $project->id, 'amenity_id' => $amenity->id, 'status' => 'planned']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps an amenity in use from being deleted', function () {
    $project = Project::factory()->create();
    $amenity = Amenity::factory()->create();
    DB::table('amenity_project')->insert(['project_id' => $project->id, 'amenity_id' => $amenity->id, 'status' => 'ready']);

    expect(fn () => DB::table('amenities')->where('id', $amenity->id)->delete())
        ->toThrow(QueryException::class, 'CONSTRAINT `amenity_project_amenity_id_foreign`');
});
