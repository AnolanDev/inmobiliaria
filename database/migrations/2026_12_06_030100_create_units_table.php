<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Units (lots, houses, apartments) of a project. Never deleted: a unit
     * created by mistake is blocked with a note. "Reserved" is not a status:
     * it is computed from the reservations (E4a).
     *
     * The price is always computed: area × value per m², rounded to the
     * nearest thousand pesos (500 rounds up). MariaDB multiplies DECIMAL
     * values exactly and its ROUND(…, -3) rounds half away from zero, so the
     * CHECK below holds the same rule as App\Support\UnitPrice, also for rows
     * written outside the application.
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('code', 30);
            $table->string('type', 20);
            $table->decimal('area_m2', 12, 2);
            $table->unsignedBigInteger('price_per_m2')->comment('whole COP per m2 used for the price');
            $table->boolean('price_per_m2_is_custom')->default(false)->comment('the administrator typed a value other than the project reference');
            $table->unsignedBigInteger('price')->comment('whole COP: area × value per m2, rounded to the thousand');
            $table->string('status', 10)->default('available');
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'code']);
            $table->index(['project_id', 'status']);
        });

        DB::statement("ALTER TABLE units
            ADD CONSTRAINT units_type_valid CHECK (type IN ('lot', 'house', 'apartment')),
            ADD CONSTRAINT units_status_valid CHECK (status IN ('available', 'blocked', 'sold')),
            ADD CONSTRAINT units_area_positive CHECK (area_m2 > 0),
            ADD CONSTRAINT units_price_per_m2_positive CHECK (price_per_m2 > 0),
            ADD CONSTRAINT units_price_is_computed CHECK (price > 0 AND price = ROUND(area_m2 * price_per_m2, -3))");
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
