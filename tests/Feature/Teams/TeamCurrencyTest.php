<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
| Spec 002, R2 (D-084): new teams take config('nestly.default_currency'). EUR is neither the
| DOP pinned in phpunit.xml nor the USD the migration used to default to, so these tests only
| pass when the value comes from the config.
*/

test('a new team takes the default currency from the config', function () {
    config(['nestly.default_currency' => 'EUR']);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('teams.store'), ['name' => 'Test Team']);

    $this->assertDatabaseHas('teams', ['name' => 'Test Team', 'currency' => 'EUR']);
});

test('the personal team of a new user takes the default currency from the config', function () {
    config(['nestly.default_currency' => 'EUR']);

    $this->post(route('register.store'), [
        'name' => 'Ana',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::where('email', 'ana@example.com')->first()->personalTeam()->currency)->toBe('EUR');
});

// A path that forgets the currency must fail instead of getting USD silently.
test('a team without a currency is rejected by the database', function () {
    expect(fn () => DB::table('teams')->insert([
        'id' => (string) Str::uuid(),
        'name' => 'No Currency',
        'slug' => 'no-currency',
        'is_personal' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(function (QueryException $exception) {
        // 23502: not_null_violation. PostgreSQL localizes the message and its quotes («currency»
        // in Spanish), but never the column name. PDO's message leaves out the SQL, which lists
        // the inserted columns, so only the column that failed can match.
        expect($exception->getCode())->toBe('23502')
            ->and($exception->getPrevious()?->getMessage())->toContain('currency');
    });
});
