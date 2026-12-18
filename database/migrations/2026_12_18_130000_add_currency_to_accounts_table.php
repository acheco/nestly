<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spec 002, R3 (D-084): every account has its own currency. Existing rows take the currency
 * of their team. No default, like teams.currency: a path that forgets it fails on NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->char('currency', 3)->nullable();
        });

        DB::statement('UPDATE accounts SET currency = teams.currency FROM teams WHERE teams.id = accounts.team_id');

        DB::statement('ALTER TABLE accounts ALTER COLUMN currency SET NOT NULL');
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_currency_format CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        // Dropping the column drops accounts_currency_format with it.
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn('currency');
        });
    }
};
