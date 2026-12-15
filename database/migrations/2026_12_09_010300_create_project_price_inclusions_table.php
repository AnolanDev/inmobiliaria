<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "El precio incluye": a short list per project, part of its legal
     * details (only administrators change it). At most 8, positions 1 to 8,
     * unique per project.
     */
    public function up(): void
    {
        Schema::create('project_price_inclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('label', 120);
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();

            $table->unique(['project_id', 'sort_order']);
        });

        DB::statement('ALTER TABLE project_price_inclusions
            ADD CONSTRAINT project_price_inclusions_position_valid CHECK (sort_order BETWEEN 1 AND 8)');
    }

    public function down(): void
    {
        Schema::dropIfExists('project_price_inclusions');
    }
};
