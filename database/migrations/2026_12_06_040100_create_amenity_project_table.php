<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The amenities of each project, in the order chosen for it, with their
     * status: ready, under construction or planned (not built yet). Both
     * foreign keys restrict: projects are never deleted, and a used amenity
     * cannot be deleted either.
     */
    public function up(): void
    {
        Schema::create('amenity_project', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('amenity_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'amenity_id']);
            // The public catalog filter (E5a): projects with an amenity that is ready or under construction.
            $table->index(['amenity_id', 'status']);
        });

        DB::statement("ALTER TABLE amenity_project
            ADD CONSTRAINT amenity_project_status_valid CHECK (status IN ('ready', 'under_construction', 'planned'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('amenity_project');
    }
};
