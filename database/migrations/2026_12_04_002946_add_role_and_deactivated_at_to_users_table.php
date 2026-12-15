<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the role and the deactivation date, and lets the password be NULL
     * while an invitation is pending (the user sets it from the e-mail link).
     *
     * Existing users (only local ones exist) become administrators through a
     * temporary default, which is dropped right away: every new row must set
     * its role explicitly, so a forgotten role can never mean "admin".
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('admin')->after('email');
            $table->dateTime('deactivated_at')->nullable()->after('role');
            $table->string('password')->nullable()->change();
        });

        DB::statement('ALTER TABLE users ALTER COLUMN role DROP DEFAULT');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'deactivated_at']);
            $table->string('password')->nullable(false)->change();
        });
    }
};
