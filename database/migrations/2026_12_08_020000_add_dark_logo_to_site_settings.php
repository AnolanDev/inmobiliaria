<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An optional logo for dark backgrounds (the footer), processed like the
     * logo: a WebP with transparency, never SVG. Without it, the footer
     * shows the trade name in white text.
     */
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('dark_logo_path')->nullable()->after('logo_height');
            $table->unsignedSmallInteger('dark_logo_width')->nullable()->after('dark_logo_path');
            $table->unsignedSmallInteger('dark_logo_height')->nullable()->after('dark_logo_width');
        });

        DB::statement('ALTER TABLE site_settings
            ADD CONSTRAINT site_settings_dark_logo_complete CHECK ((dark_logo_path IS NULL) = (dark_logo_width IS NULL) AND (dark_logo_path IS NULL) = (dark_logo_height IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE site_settings DROP CONSTRAINT site_settings_dark_logo_complete');

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['dark_logo_path', 'dark_logo_width', 'dark_logo_height']);
        });
    }
};
