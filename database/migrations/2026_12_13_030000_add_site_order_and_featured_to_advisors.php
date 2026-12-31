<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The advisors page of the public site: a "featured" mark on each
     * advisor, at most three. A CHECK cannot count rows, so the mark is a
     * slot from 1 to 3, unique: the database itself never holds a fourth
     * (like projects.featured_slot). The slot orders nothing; the page
     * follows the manual order (sort_order), which from now on only an
     * administrator changes, in "Orden en el sitio".
     */
    public function up(): void
    {
        Schema::table('advisors', function (Blueprint $table) {
            $table->unsignedTinyInteger('featured_slot')->nullable()->after('sort_order')->unique();
        });

        DB::statement('ALTER TABLE advisors
            ADD CONSTRAINT advisors_featured_slot_valid CHECK (featured_slot BETWEEN 1 AND 3)');

        $this->numberAdvisors();
    }

    /**
     * Numbers the advisors from 1 in the order the site used until now (the
     * number typed in the form, then the name, then the id), so nothing
     * changes. Public so a test can run it (the tests work on a schema that
     * is already migrated).
     */
    public function numberAdvisors(): void
    {
        $ids = DB::table('advisors')->orderBy('sort_order')->orderBy('name')->orderBy('id')->pluck('id');

        // Query builder updates: the order is not a change of the profile, so
        // updated_at stays as it was.
        foreach ($ids->values() as $index => $id) {
            DB::table('advisors')->where('id', $id)->update(['sort_order' => $index + 1]);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE advisors DROP CONSTRAINT advisors_featured_slot_valid');

        Schema::table('advisors', function (Blueprint $table) {
            $table->dropUnique(['featured_slot']);
            $table->dropColumn('featured_slot');
        });
    }
};
