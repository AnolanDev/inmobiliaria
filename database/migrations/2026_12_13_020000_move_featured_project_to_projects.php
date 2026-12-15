<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Several featured projects instead of one: a "featured" mark on each
     * project, at most five. A CHECK cannot count rows, so the mark is a
     * slot from 1 to 5, unique: the database itself never holds a sixth
     * (like site_figures). The slot orders nothing; the home page cover
     * follows the manual order. The single featured project of the site
     * settings moves to slot 1 and its column goes away.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedTinyInteger('featured_slot')->nullable()->after('sort_order')->unique();
        });

        DB::statement('ALTER TABLE projects
            ADD CONSTRAINT projects_featured_slot_valid CHECK (featured_slot BETWEEN 1 AND 5)');

        $this->markFeatured(DB::table('site_settings')->value('featured_project_id'));

        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('featured_project_id');
        });
    }

    /**
     * Gives the featured project of the site settings the first slot, draft
     * or not (a featured draft never shows on the site). Public so a test
     * can run it (the tests work on a schema that is already migrated).
     */
    public function markFeatured(mixed $projectId): void
    {
        if ($projectId === null) {
            return;
        }

        // A query builder update: updated_at (the sitemap's lastmod) stays.
        DB::table('projects')->where('id', $projectId)->update(['featured_slot' => 1]);
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->foreignId('featured_project_id')->nullable()->after('hero_subtitle')->constrained('projects')->restrictOnDelete();
        });

        DB::table('site_settings')->update([
            'featured_project_id' => DB::table('projects')->whereNotNull('featured_slot')->orderBy('sort_order')->orderBy('id')->value('id'),
        ]);

        DB::statement('ALTER TABLE projects DROP CONSTRAINT projects_featured_slot_valid');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['featured_slot']);
            $table->dropColumn('featured_slot');
        });
    }
};
