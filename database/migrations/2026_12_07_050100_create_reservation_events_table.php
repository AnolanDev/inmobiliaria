<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * History of each reservation, append-only (triggers reject UPDATE and
     * DELETE). user_id is the person who did it; NULL only when the system
     * expires a reservation. E4a writes created, expired and terms_changed;
     * E4b adds released, extended and converted (already allowed here).
     */
    public function up(): void
    {
        Schema::create('reservation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('event', 20);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('note');
            $table->dateTime('occurred_at');

            $table->index(['reservation_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE reservation_events
            ADD CONSTRAINT reservation_events_event_valid CHECK (event IN ('created', 'expired', 'released', 'extended', 'converted', 'terms_changed')),
            ADD CONSTRAINT reservation_events_user_unless_expired CHECK (user_id IS NOT NULL OR event = 'expired'),
            ADD CONSTRAINT reservation_events_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('reservation_events');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('reservation_events');
        Schema::dropIfExists('reservation_events');
    }
};
