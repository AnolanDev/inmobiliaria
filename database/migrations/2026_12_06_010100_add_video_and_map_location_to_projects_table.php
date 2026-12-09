<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A project's video (a YouTube/Vimeo link, recommended, or an uploaded
     * .mp4) and its point on the map. Links are kept as provider + id, never
     * as the pasted URL. A CHECK that evaluates to NULL passes in MariaDB, so
     * the coordinates check spells out IS NOT NULL.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('video_source', 10)->default('none')->after('balance_installments');
            $table->string('video_provider', 10)->nullable()->after('video_source');
            $table->string('video_external_id', 32)->nullable()->after('video_provider');
            $table->string('video_path')->nullable()->after('video_external_id');
            $table->string('video_poster_path')->nullable()->after('video_path')->comment('null: the cover photo');
            $table->string('legacy_video_path')->nullable()->after('video_poster_path')->comment('path on the previous website');
            $table->decimal('latitude', 10, 7)->nullable()->after('legacy_video_path');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });

        DB::statement("ALTER TABLE projects
            ADD CONSTRAINT projects_video_source_valid CHECK (video_source IN ('none', 'link', 'upload')),
            ADD CONSTRAINT projects_video_provider_valid CHECK (video_provider IS NULL OR video_provider IN ('youtube', 'vimeo')),
            ADD CONSTRAINT projects_video_is_complete CHECK (
                (video_source <> 'link' OR (video_provider IS NOT NULL AND video_external_id IS NOT NULL))
                AND (video_source <> 'upload' OR video_path IS NOT NULL)
            ),
            ADD CONSTRAINT projects_coordinates_valid CHECK (
                (latitude IS NULL AND longitude IS NULL)
                OR (latitude IS NOT NULL AND longitude IS NOT NULL
                    AND latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
            )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projects
            DROP CONSTRAINT projects_video_source_valid,
            DROP CONSTRAINT projects_video_provider_valid,
            DROP CONSTRAINT projects_video_is_complete,
            DROP CONSTRAINT projects_coordinates_valid');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'video_source', 'video_provider', 'video_external_id', 'video_path',
                'video_poster_path', 'legacy_video_path', 'latitude', 'longitude',
            ]);
        });
    }
};
