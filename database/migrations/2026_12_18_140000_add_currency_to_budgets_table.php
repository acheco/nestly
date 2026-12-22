<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 002, R11 (D-084): every budget has a currency, and there is at most one budget per
 * category, currency and period. Existing rows take the currency of their team. No default,
 * like teams.currency and accounts.currency: a path that forgets it fails on NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budgets', function (Blueprint $table) {
            $table->char('currency', 3)->nullable();
        });

        DB::statement('UPDATE budgets SET currency = teams.currency FROM teams WHERE teams.id = budgets.team_id');

        DB::statement('ALTER TABLE budgets ALTER COLUMN currency SET NOT NULL');
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_currency_format CHECK (currency ~ '^[A-Z]{3}$')");

        DB::statement('ALTER TABLE budgets DROP CONSTRAINT budgets_no_overlap');
        DB::statement(<<<'SQL'
            ALTER TABLE budgets
              ADD CONSTRAINT budgets_no_overlap
              EXCLUDE USING gist (
                team_id WITH =,
                category_id WITH =,
                currency WITH =,
                period_range WITH &&
              )
        SQL);
    }

    public function down(): void
    {
        // Dropping the column drops budgets_currency_format and the currency-aware budgets_no_overlap.
        Schema::table('budgets', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        // Fails if there are already budgets for the same category and period in different
        // currencies: without the currency they overlap, and the original exclusion rejects them.
        DB::statement(<<<'SQL'
            ALTER TABLE budgets
              ADD CONSTRAINT budgets_no_overlap
              EXCLUDE USING gist (
                team_id WITH =,
                category_id WITH =,
                period_range WITH &&
              )
        SQL);
    }
};
