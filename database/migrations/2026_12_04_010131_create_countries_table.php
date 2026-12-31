<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reference data for the location filters: country → department →
     * municipality. Colombia is loaded from DIVIPOLA (see load_colombia_locations).
     */
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->char('code', 2)->unique()->comment('ISO 3166-1 alpha-2');
            $table->string('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('countries');
    }
};
