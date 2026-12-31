<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reservation exists once the client's payment is received. It keeps a
     * copy of the sale terms at that moment (agreed price, reservation
     * amount, down payment percent and installments), so later changes to
     * the unit or the project never alter what was agreed; only an
     * administrator changes them afterwards (reservation_term_changes).
     *
     * active_unit_id is the unit while the reservation is active and NULL
     * otherwise: its unique index allows one active reservation per unit
     * (MariaDB has no partial indexes). "Current" also needs expires_at in
     * the future: Reservation::current().
     *
     * The client's data is personal (Ley 1581): only the owner advisor and
     * administrators see it (ReservationPolicy::viewClientData).
     *
     * received_on cannot be after the Bogotá date of reserved_at. Bogotá has
     * no daylight saving time, so the CHECK subtracts a fixed 5 hours.
     */
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('client_name', 120);
            $table->string('client_document_type', 10);
            $table->string('client_document_number', 20);
            $table->string('client_phone', 13);
            $table->string('client_email', 254)->nullable();
            $table->dateTime('client_consent_at');
            $table->unsignedBigInteger('agreed_price');
            $table->unsignedBigInteger('reservation_amount');
            $table->unsignedTinyInteger('down_payment_percent');
            $table->unsignedSmallInteger('down_payment_installments');
            $table->unsignedSmallInteger('balance_installments');
            $table->unsignedBigInteger('amount_received');
            $table->date('received_on');
            $table->dateTime('reserved_at');
            $table->dateTime('expires_at');
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('active_unit_id')->nullable()->storedAs("IF(status = 'active', unit_id, NULL)");
            $table->timestamps();

            $table->unique('active_unit_id');
            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->index(['unit_id', 'reserved_at']);
        });

        DB::statement("ALTER TABLE reservations
            ADD CONSTRAINT reservations_status_valid CHECK (status IN ('active', 'released', 'expired', 'converted')),
            ADD CONSTRAINT reservations_document_type_valid CHECK (client_document_type IN ('cc', 'ce', 'nit', 'passport', 'ppt')),
            ADD CONSTRAINT reservations_client_present CHECK (client_name <> '' AND client_document_number <> '' AND client_phone <> ''),
            ADD CONSTRAINT reservations_agreed_price_positive CHECK (agreed_price > 0),
            ADD CONSTRAINT reservations_amount_below_price CHECK (reservation_amount < agreed_price),
            ADD CONSTRAINT reservations_down_payment_percent_range CHECK (down_payment_percent BETWEEN 1 AND 100),
            ADD CONSTRAINT reservations_down_payment_installments_range CHECK (down_payment_installments BETWEEN 1 AND 120),
            ADD CONSTRAINT reservations_balance_installments_range CHECK (balance_installments BETWEEN 1 AND 360),
            ADD CONSTRAINT reservations_amount_received_positive CHECK (amount_received > 0),
            ADD CONSTRAINT reservations_received_not_after_reserved CHECK (received_on <= DATE(reserved_at - INTERVAL 5 HOUR)),
            ADD CONSTRAINT reservations_expires_after_reserved CHECK (expires_at > reserved_at)");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
