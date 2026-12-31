<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company's public contact details, shown on the contact page and in
     * the footer: a phone for "Llamar" (mobile or landline, the same rule as
     * an advisor's phone), an email for "Correo" (the general email stays
     * internal), the office address and the opening hours (plain text, no
     * map). All optional. The database checks the phone's format; the
     * application validates the email and keeps it in lowercase.
     */
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('public_phone', 13)->nullable()->after('whatsapp_number');
            $table->string('public_email')->nullable()->after('public_phone');
            $table->string('office_address', 200)->nullable()->after('public_email');
            $table->string('opening_hours', 200)->nullable()->after('office_address');
        });

        DB::statement("ALTER TABLE site_settings
            ADD CONSTRAINT site_settings_public_phone_valid CHECK (public_phone IS NULL OR public_phone REGEXP '^[+]57(3[0-9]{9}|60[1-8][0-9]{7})$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE site_settings DROP CONSTRAINT site_settings_public_phone_valid');

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['public_phone', 'public_email', 'office_address', 'opening_hours']);
        });
    }
};
