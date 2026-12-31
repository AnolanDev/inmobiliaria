<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Trust figures of the home page ("+300" "families with their lot"): up
     * to four, in order. The positions 1 to 4 are unique, so the database
     * itself never holds a fifth one. Without figures the band is hidden.
     */
    public function up(): void
    {
        Schema::create('site_figures', function (Blueprint $table) {
            $table->id();
            $table->string('value', 20);
            $table->string('label', 80);
            $table->unsignedTinyInteger('sort_order')->unique();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE site_figures
            ADD CONSTRAINT site_figures_position_valid CHECK (sort_order BETWEEN 1 AND 4)');
    }

    public function down(): void
    {
        Schema::dropIfExists('site_figures');
    }
};
