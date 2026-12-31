<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Corrections of a unit's code or type, append-only (triggers reject
     * UPDATE and DELETE). Area corrections change the price, so they go to
     * unit_price_changes instead. Old and new values may differ only in
     * case ("a-01" → "A-01"), which the case-insensitive collation would call
     * equal, so the application, not a CHECK, makes sure something changed.
     */
    public function up(): void
    {
        Schema::create('unit_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('field', 10);
            $table->string('old_value', 30);
            $table->string('new_value', 30);
            $table->text('note');
            $table->dateTime('occurred_at');

            $table->index(['unit_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE unit_corrections
            ADD CONSTRAINT unit_corrections_field_valid CHECK (field IN ('code', 'type')),
            ADD CONSTRAINT unit_corrections_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('unit_corrections');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('unit_corrections');
        Schema::dropIfExists('unit_corrections');
    }
};
