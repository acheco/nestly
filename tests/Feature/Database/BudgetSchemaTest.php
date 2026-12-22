<?php

use App\Enums\CategoryKind;
use App\Models\Team;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Spec 002, R11 (D-084): every budget has a currency, and there is at most one budget per category,
| currency and period. Raw inserts on purpose: Budget silently drops attributes outside its fillable,
| so only a raw insert proves what the database itself accepts. SQLSTATE and constraint name are
| checked, so a missing column can't pass for a rejected value.
*/

beforeEach(function () {
    $this->team = Team::factory()->create();
    $this->category = makeCategory($this->team, CategoryKind::Expense);

    $this->insertRawBudget = function (array $overrides = []): void {
        DB::table('budgets')->insert(array_merge([
            'id' => (string) Str::uuid(),
            'team_id' => $this->team->id,
            'category_id' => $this->category->id,
            'currency' => 'DOP',
            'limit_amount' => '5000.00',
            'period' => 'monthly',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    };
});

test('the migration fills each existing budget with the currency of its team', function () {
    $migration = require database_path('migrations/2026_12_18_140000_add_currency_to_budgets_table.php');
    $pesos = Team::factory()->create(['currency' => 'DOP']);
    $dollars = Team::factory()->create(['currency' => 'USD']);

    $migration->down();

    foreach ([$pesos, $dollars] as $team) {
        DB::table('budgets')->insert([
            'id' => (string) Str::uuid(),
            'team_id' => $team->id,
            'category_id' => makeCategory($team, CategoryKind::Expense)->id,
            'limit_amount' => '5000.00',
            'period' => 'monthly',
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $migration->up();

    expect(DB::table('budgets')->where('team_id', $pesos->id)->value('currency'))->toBe('DOP')
        ->and(DB::table('budgets')->where('team_id', $dollars->id)->value('currency'))->toBe('USD');
});

test('two budgets for the same category and period are accepted in different currencies', function () {
    ($this->insertRawBudget)(['currency' => 'DOP']);
    ($this->insertRawBudget)(['currency' => 'USD']);

    expect(DB::table('budgets')->where('category_id', $this->category->id)->pluck('currency')->sort()->values()->all())
        ->toBe(['DOP', 'USD']);
});

test('two budgets for the same category, period and currency are rejected by budgets_no_overlap', function () {
    ($this->insertRawBudget)(['currency' => 'USD']);

    expect(fn () => ($this->insertRawBudget)(['currency' => 'USD']))
        ->toThrow(function (QueryException $exception) {
            // 23P01: exclusion_violation.
            expect($exception->getCode())->toBe('23P01')
                ->and($exception->getPrevious()?->getMessage())->toContain('budgets_no_overlap');
        });
});

test('a budget without a currency is rejected by the database', function () {
    expect(fn () => ($this->insertRawBudget)(['currency' => null]))
        ->toThrow(function (QueryException $exception) {
            // 23502: not_null_violation. PDO's message leaves out the SQL, so only the column that failed can match.
            expect($exception->getCode())->toBe('23502')
                ->and($exception->getPrevious()?->getMessage())->toContain('currency');
        });
});

test('a currency that is not three capital letters is rejected by budgets_currency_format', function (string $currency) {
    expect(fn () => ($this->insertRawBudget)(['currency' => $currency]))
        ->toThrow(function (QueryException $exception) {
            expect($exception->getCode())->toBe('23514')
                ->and($exception->getPrevious()?->getMessage())->toContain('budgets_currency_format');
        });
})->with([
    'lowercase' => 'usd',
    'two letters' => 'US',
]);
