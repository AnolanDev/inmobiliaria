<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extensions: every time an administrator moves a reservation's deadline,
     * with the deadline before and after (UTC), the days added and a note.
     * Append-only (triggers reject UPDATE and DELETE); the number of rows is
     * the number of extensions. The application caps the days and the count
     * (config/reservations.php); the CHECK on days is only a hard limit.
     */
    public function up(): void
    {
        Schema::create('reservation_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('days');
            $table->dateTime('expires_before');
            $table->dateTime('expires_after');
            $table->text('note');
            $table->dateTime('occurred_at');

            $table->index(['reservation_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE reservation_extensions
            ADD CONSTRAINT reservation_extensions_days_range CHECK (days BETWEEN 1 AND 31),
            ADD CONSTRAINT reservation_extensions_later CHECK (expires_after > expires_before),
            ADD CONSTRAINT reservation_extensions_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('reservation_extensions');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('reservation_extensions');
        Schema::dropIfExists('reservation_extensions');
    }
};
