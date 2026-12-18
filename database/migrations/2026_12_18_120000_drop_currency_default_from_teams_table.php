<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Spec 002, R2 (D-084): teams take config('nestly.default_currency') in CreateTeam and the
 * factory. Without the old 'USD' default, a path that forgets the currency fails on NOT NULL
 * instead of getting USD silently.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE teams ALTER COLUMN currency DROP DEFAULT');
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE teams ALTER COLUMN currency SET DEFAULT 'USD'");
    }
};
