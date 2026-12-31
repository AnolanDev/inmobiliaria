<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Services and infrastructure of a project, apart from the amenities:
     * a fixed list (App\Enums\ProjectServiceType), one row per service the
     * project has, with an optional detail ("Acueducto veredal en cada
     * lote"). They show in the order of the list.
     */
    public function up(): void
    {
        Schema::create('project_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('service', 20);
            $table->string('detail', 160)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'service']);
        });

        DB::statement("ALTER TABLE project_services
            ADD CONSTRAINT project_services_service_valid CHECK (service IN ('water', 'electricity', 'internal_roads', 'sanitation', 'internet', 'gas'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('project_services');
    }
};
