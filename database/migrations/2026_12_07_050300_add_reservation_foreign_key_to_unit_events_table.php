<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * unit_events.reservation_id (the reservation a sale comes from, E4b)
     * was created in E3 without a foreign key because reservations did not
     * exist yet. Restrict, like every key towards a history table.
     */
    public function up(): void
    {
        Schema::table('unit_events', function (Blueprint $table) {
            $table->foreign('reservation_id')->references('id')->on('reservations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('unit_events', function (Blueprint $table) {
            $table->dropForeign(['reservation_id']);
        });
    }
};
