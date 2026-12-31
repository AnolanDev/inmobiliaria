<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The amenities catalog, managed by administrators. The icon is a name
     * from App\Enums\AmenityIcon (Lucide icons imported into
     * resources/views/flux/icon): the application validates it, so the list
     * can grow without a migration. An amenity used by a project is never
     * deleted (amenity_project restricts it): it is deactivated instead.
     */
    public function up(): void
    {
        Schema::create('amenities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('icon', 40);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->comment('inactive: kept where already used, not offered for new projects');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE amenities
            ADD CONSTRAINT amenities_name_present CHECK (name <> ''),
            ADD CONSTRAINT amenities_icon_present CHECK (icon <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('amenities');
    }
};
