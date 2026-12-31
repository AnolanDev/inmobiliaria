<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The public site's settings: one row (id 1), created here and only ever
     * updated by an administrator. The trade name, the logo and the cover
     * texts live here and in the media disk, never in the repository; while
     * they are empty the site shows neutral values.
     *
     * The logo is a WebP (never SVG: an SVG would run code in the site's
     * origin if opened directly). The favicon PNGs share a random token in
     * their file names; icon_is_custom says whether they come from an
     * uploaded square icon or from the logo. The general email is internal
     * (notices), never shown on the site.
     */
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            // Not auto-increment: MariaDB refuses a CHECK on an AUTO_INCREMENT column.
            $table->unsignedTinyInteger('id')->primary();
            $table->string('trade_name', 120)->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedSmallInteger('logo_width')->nullable();
            $table->unsignedSmallInteger('logo_height')->nullable();
            $table->string('icon_token', 40)->nullable()->comment('random prefix of the favicon PNGs');
            $table->boolean('icon_is_custom')->default(false)->comment('icons made from an uploaded square icon, not from the logo');
            $table->string('hero_title', 120)->nullable();
            $table->string('hero_highlight', 60)->nullable()->comment('part of hero_title shown in the accent color');
            $table->string('hero_subtitle', 240)->nullable();
            $table->string('whatsapp_number', 13)->nullable();
            $table->string('contact_email', 254)->nullable()->comment('internal: where notices go; never shown on the site');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE site_settings
            ADD CONSTRAINT site_settings_single_row CHECK (id = 1),
            ADD CONSTRAINT site_settings_logo_complete CHECK ((logo_path IS NULL) = (logo_width IS NULL) AND (logo_path IS NULL) = (logo_height IS NULL)),
            ADD CONSTRAINT site_settings_custom_icon_has_files CHECK (icon_is_custom = 0 OR icon_token IS NOT NULL),
            ADD CONSTRAINT site_settings_highlight_needs_title CHECK (hero_highlight IS NULL OR hero_title IS NOT NULL),
            ADD CONSTRAINT site_settings_whatsapp_valid CHECK (whatsapp_number IS NULL OR whatsapp_number REGEXP '^[+]573[0-9]{9}$')");

        DB::table('site_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('site_settings');
    }
};
