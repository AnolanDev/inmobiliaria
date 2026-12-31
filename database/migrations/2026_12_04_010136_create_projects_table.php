<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Projects (parcelaciones, condominios). Drafts may be incomplete (the
     * import from the previous website creates them that way); a published
     * project must have its location, zone and financing terms. The CHECK
     * constraints repeat the application's rules in the database.
     */
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->foreignId('municipality_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('zone', 20)->nullable();
            $table->text('description')->nullable()->comment('Markdown, rendered without HTML');

            // Financing terms, without interest. Amounts in whole COP.
            $table->unsignedBigInteger('reservation_amount')->nullable();
            $table->unsignedTinyInteger('min_down_payment_percent')->nullable();
            $table->unsignedSmallInteger('max_down_payment_installments')->nullable()->comment('1 = a single payment');
            $table->unsignedSmallInteger('max_balance_installments')->nullable();
            $table->unsignedSmallInteger('reservation_days')->default(8);

            $table->dateTime('published_at')->nullable()->index();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique()->comment('id on the previous website');
            $table->timestamps();
        });

        // Never only digits: /proyectos/{number} is the previous website's URL.
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_slug_has_letter CHECK (slug REGEXP '[a-z]')");
        DB::statement("ALTER TABLE projects ADD CONSTRAINT projects_zone_valid CHECK (zone IN ('rural', 'urban', 'tourist'))");
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_down_payment_percent_range CHECK (min_down_payment_percent BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_installments_positive CHECK (max_down_payment_installments >= 1 AND max_balance_installments >= 1)');
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_reservation_days_positive CHECK (reservation_days >= 1)');
        DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_published_is_complete CHECK (
            published_at IS NULL OR (
                municipality_id IS NOT NULL AND zone IS NOT NULL AND reservation_amount IS NOT NULL
                AND min_down_payment_percent IS NOT NULL AND max_down_payment_installments IS NOT NULL
                AND max_balance_installments IS NOT NULL
            )
        )');
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
