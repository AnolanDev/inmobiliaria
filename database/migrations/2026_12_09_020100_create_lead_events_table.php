<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * History of each visit request, append-only (triggers reject UPDATE
     * and DELETE, also from phpMyAdmin). user_id is the person who did it;
     * NULL only for what the visitor or the system does (received,
     * repeated, auto-assigned).
     *
     * Unlike the other histories, its foreign key cascades: MariaDB does not
     * fire triggers on cascading actions, so deleting a request (at the end
     * of its retention period, or when its owner asks) takes its history
     * with it, while nobody can delete history rows by hand.
     */
    public function up(): void
    {
        Schema::create('lead_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20);
            $table->string('status', 10)->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('note')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['lead_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE lead_events
            ADD CONSTRAINT lead_events_event_valid CHECK (event IN ('received', 'repeated', 'assigned', 'status_changed', 'note_added')),
            ADD CONSTRAINT lead_events_status_valid CHECK (status IS NULL OR status IN ('new', 'contacted', 'closed')),
            ADD CONSTRAINT lead_events_status_with_change CHECK ((event = 'status_changed') = (status IS NOT NULL)),
            ADD CONSTRAINT lead_events_user_for_staff_events CHECK (user_id IS NOT NULL OR event IN ('received', 'repeated', 'assigned')),
            ADD CONSTRAINT lead_events_note_for_staff_events CHECK (event NOT IN ('status_changed', 'note_added') OR COALESCE(note, '') <> '')");

        AppendOnlyTable::protect('lead_events');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('lead_events');
        Schema::dropIfExists('lead_events');
    }
};
