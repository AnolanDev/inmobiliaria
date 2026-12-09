<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Financing terms are fixed per project, not ranges the customer picks
     * from: the down payment is a fixed percent paid in a fixed number of
     * monthly installments, and the balance a fixed number of installments.
     *
     * One ALTER TABLE (atomic DDL in MariaDB 10.6+): the CHECK constraints
     * that name the old columns are dropped and added again around the rename,
     * so a failure leaves the table as it was.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE projects
            DROP CONSTRAINT projects_down_payment_percent_range,
            DROP CONSTRAINT projects_installments_positive,
            DROP CONSTRAINT projects_published_is_complete,
            RENAME COLUMN min_down_payment_percent TO down_payment_percent,
            RENAME COLUMN max_down_payment_installments TO down_payment_installments,
            RENAME COLUMN max_balance_installments TO balance_installments,
            ADD CONSTRAINT projects_down_payment_percent_range CHECK (down_payment_percent BETWEEN 1 AND 100),
            ADD CONSTRAINT projects_installments_positive CHECK (down_payment_installments >= 1 AND balance_installments >= 1),
            ADD CONSTRAINT projects_published_is_complete CHECK (
                published_at IS NULL OR (
                    municipality_id IS NOT NULL AND zone IS NOT NULL AND reservation_amount IS NOT NULL
                    AND down_payment_percent IS NOT NULL AND down_payment_installments IS NOT NULL
                    AND balance_installments IS NOT NULL
                )
            )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE projects
            DROP CONSTRAINT projects_down_payment_percent_range,
            DROP CONSTRAINT projects_installments_positive,
            DROP CONSTRAINT projects_published_is_complete,
            RENAME COLUMN down_payment_percent TO min_down_payment_percent,
            RENAME COLUMN down_payment_installments TO max_down_payment_installments,
            RENAME COLUMN balance_installments TO max_balance_installments,
            ADD CONSTRAINT projects_down_payment_percent_range CHECK (min_down_payment_percent BETWEEN 0 AND 100),
            ADD CONSTRAINT projects_installments_positive CHECK (max_down_payment_installments >= 1 AND max_balance_installments >= 1),
            ADD CONSTRAINT projects_published_is_complete CHECK (
                published_at IS NULL OR (
                    municipality_id IS NOT NULL AND zone IS NOT NULL AND reservation_amount IS NOT NULL
                    AND min_down_payment_percent IS NOT NULL AND max_down_payment_installments IS NOT NULL
                    AND max_balance_installments IS NOT NULL
                )
            )');
    }
};
