<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Visit requests from the public site ("Agende su visita"). The
     * visitor's data is personal (Ley 1581): only the assigned advisor and
     * administrators see it (LeadPolicy::viewContactData). The visitor
     * accepts the privacy policy in force: privacy_policy_id is that
     * version (published versions are never deleted) and
     * privacy_accepted_at, when. The IP is never stored: it only feeds the
     * rate limiter, in the cache.
     *
     * last_activity_at moves with every change (a status, an assignment, a
     * repeated request); leads:purge deletes the requests that have not
     * moved in two years, with their history.
     */
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('phone', 13);
            $table->string('email', 254)->nullable();
            $table->string('preference', 20);
            $table->string('message', 1000)->nullable();
            $table->string('status', 10)->default('new');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('privacy_policy_id')->constrained()->restrictOnDelete();
            $table->dateTime('privacy_accepted_at');
            $table->dateTime('last_activity_at');
            $table->timestamps();

            $table->index(['assigned_user_id', 'status']);
            $table->index(['status', 'created_at']);
            $table->index('last_activity_at');
            $table->index(['project_id', 'phone', 'created_at']);
        });

        DB::statement("ALTER TABLE leads
            ADD CONSTRAINT leads_name_present CHECK (name <> ''),
            ADD CONSTRAINT leads_phone_valid CHECK (phone REGEXP '^[+]573[0-9]{9}$'),
            ADD CONSTRAINT leads_preference_valid CHECK (preference IN ('this_weekend', 'weekdays', 'call_me')),
            ADD CONSTRAINT leads_status_valid CHECK (status IN ('new', 'contacted', 'closed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
