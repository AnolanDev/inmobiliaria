<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A generic starting catalog, so every environment has the same
     * amenities. Names are reference data in Spanish (like the
     * municipalities), not interface text. Administrators rename, reorder,
     * deactivate or add amenities from the panel.
     *
     * @var list<array{0: string, 1: string}> name, icon
     */
    private const AMENITIES = [
        ['Piscina', 'waves-ladder'],
        ['Zona BBQ', 'flame-kindling'],
        ['Parque infantil', 'toy-brick'],
        ['Gimnasio', 'dumbbell'],
        ['Admite mascotas', 'paw-print'],
        ['Zonas verdes', 'trees'],
        ['Lago de pesca', 'fish'],
        ['Cancha', 'volleyball'],
        ['Salón social', 'party-popper'],
        ['Cerca al mar', 'waves-horizontal'],
        ['Vías internas', 'route'],
        ['Agua potable', 'droplet'],
        ['Energía eléctrica', 'zap'],
        ['Portería / vigilancia', 'shield-user'],
        ['Senderos', 'footprints'],
    ];

    public function up(): void
    {
        $now = now();
        $rows = [];

        foreach (self::AMENITIES as $index => [$name, $icon]) {
            $rows[] = [
                'name' => $name,
                'icon' => $icon,
                'sort_order' => $index + 1,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('amenities')->insert($rows);
    }

    /**
     * Removes the starting amenities that no project uses.
     */
    public function down(): void
    {
        DB::table('amenities')
            ->whereIn('name', array_column(self::AMENITIES, 0))
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('amenity_project')->whereColumn('amenity_project.amenity_id', 'amenities.id'))
            ->delete();
    }
};
