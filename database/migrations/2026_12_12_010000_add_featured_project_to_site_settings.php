<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The project on the home page cover, chosen by an administrator among
     * the published ones. Optional: without it, or once it is no longer
     * published, the home page shows the last published project. Projects
     * are never deleted, so the key restricts.
     */
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->foreignId('featured_project_id')->nullable()->after('hero_subtitle')->constrained('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('featured_project_id');
        });
    }
};
