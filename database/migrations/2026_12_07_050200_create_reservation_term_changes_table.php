<?php

use App\Support\AppendOnlyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Negotiated terms: every change an administrator makes to a
     * reservation's copy of the terms, with the values before and after and
     * a note. Append-only (triggers reject UPDATE and DELETE). Its own table,
     * like the unit histories, so that every column can be required.
     */
    public function up(): void
    {
        Schema::create('reservation_term_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('agreed_price_before');
            $table->unsignedBigInteger('agreed_price_after');
            $table->unsignedBigInteger('reservation_amount_before');
            $table->unsignedBigInteger('reservation_amount_after');
            $table->unsignedTinyInteger('down_payment_percent_before');
            $table->unsignedTinyInteger('down_payment_percent_after');
            $table->unsignedSmallInteger('down_payment_installments_before');
            $table->unsignedSmallInteger('down_payment_installments_after');
            $table->unsignedSmallInteger('balance_installments_before');
            $table->unsignedSmallInteger('balance_installments_after');
            $table->text('note');
            $table->dateTime('occurred_at');

            $table->index(['reservation_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE reservation_term_changes
            ADD CONSTRAINT reservation_term_changes_note_present CHECK (note <> '')");

        AppendOnlyTable::protect('reservation_term_changes');
    }

    public function down(): void
    {
        AppendOnlyTable::unprotect('reservation_term_changes');
        Schema::dropIfExists('reservation_term_changes');
    }
};
