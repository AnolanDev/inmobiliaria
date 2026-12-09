<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The project's reference value per square metre (whole COP): new units
     * take it unless the administrator types another one. An internal rule:
     * only administrators see it, and changing it never reprices existing
     * units by itself. A draft may lack it.
     */
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->unsignedBigInteger('reference_price_per_m2')->nullable()->after('reservation_days')
                ->comment('whole COP per m2, internal: only administrators');
        });

        DB::statement('ALTER TABLE projects
            ADD CONSTRAINT projects_reference_price_per_m2_positive CHECK (reference_price_per_m2 IS NULL OR reference_price_per_m2 > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projects DROP CONSTRAINT projects_reference_price_per_m2_positive');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('reference_price_per_m2');
        });
    }
};
