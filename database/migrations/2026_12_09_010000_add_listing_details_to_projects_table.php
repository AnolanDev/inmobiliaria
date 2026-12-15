<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the public page tells beyond the description, all optional: a
     * short summary, the legal details (deed type, subdivision license; only
     * administrators change them), the brochure (a PDF on a private disk,
     * served by a route as a download) and the masterplan (a WebP image with
     * its thumbnail). A CHECK that evaluates to NULL passes in MariaDB, so
     * the deed check compares with COALESCE.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('summary', 280)->nullable()->after('description');
            $table->string('deed_type', 20)->nullable()->after('summary');
            $table->string('deed_type_other', 120)->nullable()->after('deed_type');
            $table->string('subdivision_license_number', 60)->nullable()->after('deed_type_other');
            $table->date('subdivision_license_date')->nullable()->after('subdivision_license_number');
            $table->string('brochure_path')->nullable()->after('video_poster_path')->comment('on the private disk');
            $table->unsignedInteger('brochure_kilobytes')->nullable()->after('brochure_path');
            $table->string('masterplan_path')->nullable()->after('brochure_kilobytes');
            $table->string('masterplan_thumb_path')->nullable()->after('masterplan_path');
            $table->unsignedSmallInteger('masterplan_width')->nullable()->after('masterplan_thumb_path');
            $table->unsignedSmallInteger('masterplan_height')->nullable()->after('masterplan_width');
        });

        DB::statement("ALTER TABLE projects
            ADD CONSTRAINT projects_deed_type_valid CHECK (deed_type IS NULL OR deed_type IN ('individual', 'in_process', 'other')),
            ADD CONSTRAINT projects_deed_other_has_text CHECK ((COALESCE(deed_type, '') = 'other') = (deed_type_other IS NOT NULL)),
            ADD CONSTRAINT projects_brochure_complete CHECK ((brochure_path IS NULL) = (brochure_kilobytes IS NULL)),
            ADD CONSTRAINT projects_masterplan_complete CHECK (
                (masterplan_path IS NULL) = (masterplan_thumb_path IS NULL)
                AND (masterplan_path IS NULL) = (masterplan_width IS NULL)
                AND (masterplan_path IS NULL) = (masterplan_height IS NULL)
            )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projects
            DROP CONSTRAINT projects_deed_type_valid,
            DROP CONSTRAINT projects_deed_other_has_text,
            DROP CONSTRAINT projects_brochure_complete,
            DROP CONSTRAINT projects_masterplan_complete');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn([
                'summary', 'deed_type', 'deed_type_other', 'subdivision_license_number', 'subdivision_license_date',
                'brochure_path', 'brochure_kilobytes', 'masterplan_path', 'masterplan_thumb_path', 'masterplan_width', 'masterplan_height',
            ]);
        });
    }
};
