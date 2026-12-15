<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The order of the advisors within each project, chosen in "Elegir
     * asesores" and followed by the public site. Existing assignments start
     * at 0, so they keep the advisors' general order until someone sorts
     * them. The new (project_id, sort_order) index replaces (project_id),
     * its prefix, which also serves the foreign key.
     */
    public function up(): void
    {
        Schema::table('advisor_project', function (Blueprint $table) {
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->index(['project_id', 'sort_order']);
            $table->dropIndex(['project_id']);
        });
    }

    public function down(): void
    {
        Schema::table('advisor_project', function (Blueprint $table) {
            $table->index('project_id');
            $table->dropIndex(['project_id', 'sort_order']);
            $table->dropColumn('sort_order');
        });
    }
};
