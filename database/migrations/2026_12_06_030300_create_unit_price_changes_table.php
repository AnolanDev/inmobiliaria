<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Price history of each unit, append-only (triggers reject UPDATE and
     * DELETE). A separate table from unit_events: a price change needs area,
     * value per m² and price before and after, a status change needs from and
     * to; one table would make every column nullable and the database could
     * no longer tell a complete row.
     *
     * Creation (form or CSV) records the first price with no "before"
     * values; every later change (an edit, or the project's new reference
     * value applied to its units) records both.
     */
    public function up(): void
    {
        Schema::create('unit_price_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('source', 20);
            $table->decimal('area_m2_before', 12, 2)->nullable();
            $table->decimal('area_m2_after', 12, 2);
            $table->unsignedBigInteger('price_per_m2_before')->nullable();
            $table->unsignedBigInteger('price_per_m2_after');
            $table->unsignedBigInteger('price_before')->nullable();
            $table->unsignedBigInteger('price_after');
            $table->boolean('custom_before')->nullable();
            $table->boolean('custom_after');
            $table->text('note');
            $table->dateTime('occurred_at');

            $table->index(['unit_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE unit_price_changes
            ADD CONSTRAINT unit_price_changes_source_valid CHECK (source IN ('created', 'csv_import', 'edit', 'reference_update')),
            ADD CONSTRAINT unit_price_changes_before_matches_source CHECK (
                (source IN ('created', 'csv_import')
                    AND area_m2_before IS NULL AND price_per_m2_before IS NULL AND price_before IS NULL AND custom_before IS NULL)
                OR (source IN ('edit', 'reference_update')
                    AND area_m2_before IS NOT NULL AND price_per_m2_before IS NOT NULL AND price_before IS NOT NULL AND custom_before IS NOT NULL)
            ),
            ADD CONSTRAINT unit_price_changes_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('unit_price_changes');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('unit_price_changes');
        Schema::dropIfExists('unit_price_changes');
    }
};
