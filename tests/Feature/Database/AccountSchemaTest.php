<?php

use App\Enums\AccountType;
use App\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->team = Team::factory()->create();

    // Raw insert on purpose: it bypasses the AccountType cast, so the database
    // constraint is the only thing between the value and the table. A team
    // account with no owner, so accounts_visibility_owner_consistent stays quiet.
    $this->insertRawAccount = function (array $overrides = []): void {
        DB::table('accounts')->insert(array_merge([
            'id' => (string) Str::uuid(),
            'team_id' => $this->team->id,
            'name' => 'Raw account',
            'type' => AccountType::Checking->value,
            'currency' => 'DOP',
            'visibility' => 'team',
            'owner_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    };
});

// Dataset built from the enum: a case added to AccountType but not to the
// CHECK makes this test fail, which is exactly the drift we want to catch.
test('every AccountType case is accepted', function (string $type) {
    ($this->insertRawAccount)(['type' => $type]);

    expect(DB::table('accounts')->where('team_id', $this->team->id)->where('name', 'Raw account')->value('type'))
        ->toBe($type);
})->with(array_column(AccountType::cases(), 'value'));

test('an unknown type is rejected by accounts_type_valid', function () {
    expect(fn () => ($this->insertRawAccount)(['type' => 'loan']))
        ->toThrow(QueryException::class, 'accounts_type_valid');
});

/*
| Spec 002, R3 (D-084): every account has its own currency, an ISO 4217 code in capitals.
| SQLSTATE and constraint name are checked, so a missing column can't pass for a rejected value.
*/
test('a currency that is not three capital letters is rejected by accounts_currency_format', function (string $currency) {
    expect(fn () => ($this->insertRawAccount)(['currency' => $currency]))
        ->toThrow(function (QueryException $exception) {
            expect($exception->getCode())->toBe('23514')
                ->and($exception->getPrevious()?->getMessage())->toContain('accounts_currency_format');
        });
})->with([
    'lowercase' => 'usd',
    'two letters' => 'US',
]);

test('an account without a currency is rejected by the database', function () {
    expect(fn () => ($this->insertRawAccount)(['currency' => null]))
        ->toThrow(function (QueryException $exception) {
            // 23502: not_null_violation. PDO's message leaves out the SQL, so only the column that failed can match.
            expect($exception->getCode())->toBe('23502')
                ->and($exception->getPrevious()?->getMessage())->toContain('currency');
        });
});

/*
| D-111: an account name is unique within its team, case-insensitively, archived accounts included.
*/
test('a repeated name in the same team is rejected by accounts_team_name_unique', function (string $repeated, bool $firstArchived) {
    ($this->insertRawAccount)(['name' => 'Ahorro', 'archived' => $firstArchived]);

    // Inside DB::transaction (a savepoint here), so the failed insert doesn't abort the test's
    // transaction and the rows can be checked afterwards.
    expect(fn () => DB::transaction(fn () => ($this->insertRawAccount)(['name' => $repeated])))
        ->toThrow(function (QueryException $exception) {
            // 23505: unique_violation.
            expect($exception->getCode())->toBe('23505')
                ->and($exception->getPrevious()?->getMessage())->toContain('accounts_team_name_unique');
        });

    expect(DB::table('accounts')->where('team_id', $this->team->id)->pluck('name')->all())->toBe(['Ahorro']);
})->with([
    'other case' => ['AHORRO', false],
    'the other one is archived' => ['ahorro', true],
]);

test('the same name is accepted in different teams', function () {
    $otherTeam = Team::factory()->create();

    ($this->insertRawAccount)(['name' => 'Ahorro']);
    ($this->insertRawAccount)(['name' => 'Ahorro', 'team_id' => $otherTeam->id]);

    expect(DB::table('accounts')->where('name', 'Ahorro')->count())->toBe(2);
});

test('the name index migration aborts when a team already repeats a name', function () {
    $migration = require database_path('migrations/2026_12_22_120000_add_unique_name_index_to_accounts_table.php');
    $migration->down();

    ($this->insertRawAccount)(['name' => 'Ahorro']);
    ($this->insertRawAccount)(['name' => 'AHORRO']);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'D-111');

    expect(DB::table('pg_indexes')->where('indexname', 'accounts_team_name_unique')->exists())->toBeFalse()
        ->and(DB::table('accounts')->where('team_id', $this->team->id)->pluck('name')->sort()->values()->all())
        ->toBe(['AHORRO', 'Ahorro']);
});

test('the name index migration creates the index per team when no team repeats a name', function () {
    $migration = require database_path('migrations/2026_12_22_120000_add_unique_name_index_to_accounts_table.php');
    $migration->down();

    ($this->insertRawAccount)(['name' => 'Ahorro']);
    ($this->insertRawAccount)(['name' => 'Ahorro', 'team_id' => Team::factory()->create()->id]);

    $migration->up();

    expect(DB::table('pg_indexes')->where('indexname', 'accounts_team_name_unique')->value('indexdef'))
        ->toBeString()
        ->toContain('UNIQUE INDEX')
        ->toContain('(team_id, lower((name)::text))');
});

test('the migration fills each existing account with the currency of its team', function () {
    $migration = require database_path('migrations/2026_12_18_130000_add_currency_to_accounts_table.php');
    $pesos = Team::factory()->create(['currency' => 'DOP']);
    $dollars = Team::factory()->create(['currency' => 'USD']);

    $migration->down();

    foreach ([$pesos, $dollars] as $team) {
        DB::table('accounts')->insert([
            'id' => (string) Str::uuid(),
            'team_id' => $team->id,
            'name' => 'Before the migration',
            'type' => AccountType::Checking->value,
            'visibility' => 'team',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $migration->up();

    expect(DB::table('accounts')->where('team_id', $pesos->id)->value('currency'))->toBe('DOP')
        ->and(DB::table('accounts')->where('team_id', $dollars->id)->value('currency'))->toBe('USD');
});
