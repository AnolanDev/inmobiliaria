<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status history of each unit, append-only (triggers reject UPDATE and
     * DELETE). from_status is NULL when the unit is created. Only a person
     * changes the stored status, so user_id is never NULL. reservation_id
     * points to the reservation a sale comes from; its foreign key arrives
     * with the reservations table (E4a).
     */
    public function up(): void
    {
        Schema::create('unit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->text('note');
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['unit_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE unit_events
            ADD CONSTRAINT unit_events_from_status_valid CHECK (from_status IS NULL OR from_status IN ('available', 'blocked', 'sold')),
            ADD CONSTRAINT unit_events_to_status_valid CHECK (to_status IN ('available', 'blocked', 'sold')),
            ADD CONSTRAINT unit_events_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('unit_events');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('unit_events');
        Schema::dropIfExists('unit_events');
    }
};
