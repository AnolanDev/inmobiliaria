<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The manual order of the projects on the public site (home page and
     * catalog), set by an administrator in "Orden en el sitio". The site
     * reads it with the id as tiebreaker; new projects get the number after
     * the highest.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0)->after('published_at')->index();
        });

        $this->numberProjects();
    }

    /**
     * Numbers the projects in the order the site showed until now, so it
     * does not change: the published ones from the most recent, then the
     * drafts in the order they were created. Public so a test can run it
     * (the tests work on a schema that is already migrated).
     */
    public function numberProjects(): void
    {
        $published = DB::table('projects')->whereNotNull('published_at')
            ->orderByDesc('published_at')->orderByDesc('id')->pluck('id');
        $drafts = DB::table('projects')->whereNull('published_at')->orderBy('id')->pluck('id');

        // Query builder updates: the order is not a change of the project, so
        // updated_at (the sitemap's lastmod) stays as it was.
        foreach ($published->concat($drafts)->values() as $index => $id) {
            DB::table('projects')->where('id', $id)->update(['sort_order' => $index + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
