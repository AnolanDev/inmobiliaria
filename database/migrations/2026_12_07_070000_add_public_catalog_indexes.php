<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the public catalog's filters and its "N available from $ X":
     *
     * - units (project_id, status, price): the available units of a project,
     *   their lowest price and the "price up to" filter. It replaces
     *   (project_id, status), its prefix.
     * - units (project_id, type, status): the unit type filter.
     * - projects (published_at, zone): published projects by zone.
     */
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->index(['project_id', 'status', 'price']);
            $table->index(['project_id', 'type', 'status']);
            $table->dropIndex(['project_id', 'status']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->index(['published_at', 'zone']);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['published_at', 'zone']);
        });

        Schema::table('units', function (Blueprint $table) {
            $table->index(['project_id', 'status']);
            $table->dropIndex(['project_id', 'type', 'status']);
            $table->dropIndex(['project_id', 'status', 'price']);
        });
    }
};
