<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * D-111: an account name is unique within its team, case-insensitively, archived accounts
 * included. ConstraintViolations translates a violation of this index to a 422 on name.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->abortIfAnyTeamRepeatsAName();

        DB::statement('CREATE UNIQUE INDEX accounts_team_name_unique ON accounts (team_id, lower(name))');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX accounts_team_name_unique');
    }

    /** Runs before any change, so existing duplicates stop the migration instead of being renamed silently. */
    private function abortIfAnyTeamRepeatsAName(): void
    {
        $repeated = (int) DB::scalar(<<<'SQL'
            SELECT count(*) FROM (
                SELECT 1 FROM accounts GROUP BY team_id, lower(name) HAVING count(*) > 1
            ) AS repeated_names
        SQL);

        if ($repeated > 0) {
            throw new RuntimeException("D-111: {$repeated} account names are repeated within a team (ignoring case). Rename them before migrating.");
        }
    }
};
