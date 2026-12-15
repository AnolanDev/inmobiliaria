<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company's social networks, shown as icons in the site's footer.
     * Columns, not JSON: each one is restricted. The database only demands
     * https; the application checks that the address belongs to that
     * network (App\Enums\SocialNetwork::accepts()).
     */
    private const COLUMNS = ['facebook_url', 'instagram_url', 'tiktok_url', 'linkedin_url'];

    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $previous = 'contact_email';

            foreach (self::COLUMNS as $column) {
                $table->string($column)->nullable()->after($previous);
                $previous = $column;
            }
        });

        foreach (self::COLUMNS as $column) {
            DB::statement("ALTER TABLE site_settings
                ADD CONSTRAINT site_settings_{$column}_https CHECK ({$column} IS NULL OR {$column} LIKE 'https://%')");
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $column) {
            DB::statement("ALTER TABLE site_settings DROP CONSTRAINT site_settings_{$column}_https");
        }

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
