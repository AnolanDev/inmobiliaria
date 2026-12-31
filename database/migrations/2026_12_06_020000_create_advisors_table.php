<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Advisor profiles: what the public site shows about the people who
     * sell. Phone, WhatsApp, email and social links are personal data (Ley
     * 1581): the site shows them only for public advisors, and an advisor is
     * public only after recording that they authorized it.
     *
     * Phones are stored as +57 and ten digits: a mobile (3…) or, for the
     * phone only, a landline (60 and the area digit). WhatsApp is mobile
     * only. A profile may be linked to a panel account (user_id).
     */
    public function up(): void
    {
        Schema::create('advisors', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('email')->nullable();
            $table->string('phone', 13)->nullable();
            $table->string('whatsapp', 13)->nullable();
            $table->string('photo_path')->nullable();
            $table->json('social_links')->nullable()->comment('opaque: network => URL, shown only for public advisors');
            $table->boolean('is_public')->default(false);
            $table->dateTime('public_authorized_at')->nullable()->comment('last time the advisor authorized publishing their contact data (UTC)');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique()->comment('id on the previous website');
            $table->timestamps();

            $table->index(['is_public', 'sort_order']);
        });

        DB::statement("ALTER TABLE advisors
            ADD CONSTRAINT advisors_public_is_authorized CHECK (is_public = 0 OR public_authorized_at IS NOT NULL),
            ADD CONSTRAINT advisors_phone_valid CHECK (phone IS NULL OR phone REGEXP '^[+]57(3[0-9]{9}|60[1-8][0-9]{7})$'),
            ADD CONSTRAINT advisors_whatsapp_valid CHECK (whatsapp IS NULL OR whatsapp REGEXP '^[+]573[0-9]{9}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('advisors');
    }
};
