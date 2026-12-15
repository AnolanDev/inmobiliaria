<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Travel times to a project ("El pueblo · 1 h"), in the order chosen for
     * it: at most 8, positions 1 to 8, unique per project.
     */
    public function up(): void
    {
        Schema::create('project_travel_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('place', 80);
            $table->unsignedSmallInteger('minutes');
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();

            $table->unique(['project_id', 'sort_order']);
        });

        DB::statement('ALTER TABLE project_travel_times
            ADD CONSTRAINT project_travel_times_minutes_valid CHECK (minutes BETWEEN 1 AND 1440),
            ADD CONSTRAINT project_travel_times_position_valid CHECK (sort_order BETWEEN 1 AND 8)');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_travel_times');
    }
};
