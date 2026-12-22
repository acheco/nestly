<?php

use App\Enums\TeamRole;
use App\Models\Account;
use App\Models\Team;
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

/*
| Spec 002, R2 (D-113): owner and admin change the team currency through PATCH teams.update,
| with the same permission as editing the team (TeamPolicy::update). The team factory starts in
| DOP (phpunit.xml), so a currency that is not saved stays DOP.
*/

test('owners and admins can change the team currency', function (TeamRole $role) {
    $team = Team::factory()->create(['name' => 'Familia']);
    $user = teamUser($team, $role);

    $this->actingAs($user)
        ->patch(route('teams.update', $team), ['name' => 'Familia', 'currency' => 'USD'])
        ->assertRedirect(route('teams.edit', $team));

    expect($team->fresh()->currency)->toBe('USD');
})->with([
    'owner' => [TeamRole::Owner],
    'admin' => [TeamRole::Admin],
]);

test('members and viewers cannot change the team currency', function (TeamRole $role) {
    $team = Team::factory()->create(['name' => 'Familia']);
    $user = teamUser($team, $role);

    $this->actingAs($user)
        ->patch(route('teams.update', $team), ['name' => 'Renamed', 'currency' => 'USD'])
        ->assertForbidden();

    $team->refresh();
    expect($team->currency)->toBe('DOP')
        ->and($team->name)->toBe('Familia');
})->with([
    'member' => [TeamRole::Member],
    'viewer' => [TeamRole::Viewer],
]);

test('a currency outside the supported list is rejected', function (string $currency) {
    $team = Team::factory()->create(['name' => 'Familia']);
    $owner = teamUser($team, TeamRole::Owner);

    $this->actingAs($owner)
        ->patch(route('teams.update', $team), ['name' => 'Renamed', 'currency' => $currency])
        ->assertSessionHasErrors('currency');

    $team->refresh();
    expect($team->currency)->toBe('DOP')
        ->and($team->name)->toBe('Familia');
})->with([
    'not in the list' => 'GBP',
    'lowercase' => 'usd',
    'empty' => '',
]);

// D-084: teams.currency is only the default for new accounts; existing accounts keep theirs.
test('changing the team currency leaves the accounts untouched', function () {
    $team = Team::factory()->create(['name' => 'Familia']);
    $owner = teamUser($team, TeamRole::Owner);
    $pesos = Account::factory()->create(['team_id' => $team->id, 'currency' => 'DOP']);
    $euros = Account::factory()->create(['team_id' => $team->id, 'currency' => 'EUR']);

    $this->actingAs($owner)
        ->patch(route('teams.update', $team), ['name' => 'Familia', 'currency' => 'USD'])
        ->assertSessionHasNoErrors();

    expect($team->fresh()->currency)->toBe('USD')
        ->and($pesos->fresh()->currency)->toBe('DOP')
        ->and($euros->fresh()->currency)->toBe('EUR');
});

// Editing only the name must not reset the currency, for example to the configured default.
test('updating the team without a currency keeps the current one', function () {
    $team = Team::factory()->create(['name' => 'Familia', 'currency' => 'USD']);
    $owner = teamUser($team, TeamRole::Owner);

    $this->actingAs($owner)
        ->patch(route('teams.update', $team), ['name' => 'Renamed'])
        ->assertSessionHasNoErrors();

    $team->refresh();
    expect($team->currency)->toBe('USD')
        ->and($team->name)->toBe('Renamed');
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
