<?php

use App\Actions\Accounts\CreateAccountAction;
use App\DTOs\Accounts\CreateAccountData;
use App\Enums\AccountType;
use App\Enums\AccountVisibility;
use App\Enums\TeamRole;
use App\Models\Account;
use App\Models\Team;
use App\Support\ConstraintViolations;
use Illuminate\Database\QueryException;

/*
| Spec 002, R4: POST accounts. Test values differ from every default: EUR (the config default is
| DOP), savings (the factory uses checking) and a non-zero initial balance.
*/

beforeEach(function () {
    $this->team = Team::factory()->create(['currency' => 'DOP']);

    $this->payload = fn (array $overrides = []): array => array_merge([
        'name' => 'Ahorro vacaciones',
        'type' => AccountType::Savings->value,
        'currency' => 'EUR',
        'initial_balance' => '2500.75',
        'visibility' => AccountVisibility::Team->value,
    ], $overrides);
});

test('owners and admins create team accounts', function (TeamRole $role) {
    $user = teamUser($this->team, $role);

    $this->actingAs($user)
        ->post(route('accounts.store', $this->team), ($this->payload)())
        ->assertRedirect(route('accounts.index', $this->team))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('Account created.')]);

    $account = $this->team->accounts()->sole();
    expect($account->name)->toBe('Ahorro vacaciones')
        ->and($account->type)->toBe(AccountType::Savings)
        ->and($account->currency)->toBe('EUR')
        ->and($account->initial_balance)->toBe('2500.75')
        ->and($account->current_balance)->toBe('2500.75')
        ->and($account->visibility)->toBe(AccountVisibility::Team)
        ->and($account->owner_id)->toBeNull()
        ->and($account->archived)->toBeFalse();
})->with([
    'owner' => [TeamRole::Owner],
    'admin' => [TeamRole::Admin],
]);

test('members and viewers cannot create team accounts', function (TeamRole $role) {
    $user = teamUser($this->team, $role);

    $this->actingAs($user)
        ->post(route('accounts.store', $this->team), ($this->payload)())
        ->assertForbidden();

    expect($this->team->accounts()->exists())->toBeFalse();
})->with([
    'member' => [TeamRole::Member],
    'viewer' => [TeamRole::Viewer],
]);

test('every role but viewer creates a private account it owns', function (TeamRole $role) {
    $user = teamUser($this->team, $role);

    $this->actingAs($user)
        ->post(route('accounts.store', $this->team), ($this->payload)(['visibility' => AccountVisibility::Private->value]))
        ->assertRedirect(route('accounts.index', $this->team));

    $account = $this->team->accounts()->sole();
    expect($account->visibility)->toBe(AccountVisibility::Private)
        ->and($account->owner_id)->toBe($user->id);
})->with([
    'owner' => [TeamRole::Owner],
    'admin' => [TeamRole::Admin],
    'member' => [TeamRole::Member],
]);

test('viewers cannot create private accounts', function () {
    $viewer = teamUser($this->team, TeamRole::Viewer);

    $this->actingAs($viewer)
        ->post(route('accounts.store', $this->team), ($this->payload)(['visibility' => AccountVisibility::Private->value]))
        ->assertForbidden();

    expect($this->team->accounts()->exists())->toBeFalse();
});

// D-013, D-014: a business rule, so the action rejects it with a 422, not the policy.
test('a private account in a personal team is rejected and nothing is created', function () {
    $personal = Team::factory()->personal()->create();
    $owner = teamUser($personal, TeamRole::Owner);

    $this->actingAs($owner)
        ->post(route('accounts.store', $personal), ($this->payload)(['visibility' => AccountVisibility::Private->value]))
        ->assertSessionHasErrors(['visibility' => __('Private accounts cannot be created in a personal team.')]);

    expect($personal->accounts()->exists())->toBeFalse();
});

// R4: the form hides the visibility in personal teams, so a missing one means a team account.
test('without a visibility the account is a team account', function () {
    $personal = Team::factory()->personal()->create();
    $owner = teamUser($personal, TeamRole::Owner);

    $this->actingAs($owner)
        ->post(route('accounts.store', $personal), ($this->payload)(['visibility' => null]))
        ->assertSessionHasNoErrors();

    expect($personal->accounts()->sole()->visibility)->toBe(AccountVisibility::Team);
});

// R4: a family team shows the visibility field, so the request must carry it.
test('in a family team the visibility is required', function (bool $sendNull) {
    $owner = teamUser($this->team, TeamRole::Owner);
    $payload = ($this->payload)();

    if ($sendNull) {
        $payload['visibility'] = null;
    } else {
        unset($payload['visibility']);
    }

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), $payload)
        ->assertSessionHasErrors([
            'visibility' => __('validation.required', ['attribute' => __('validation.attributes.visibility')]),
        ]);

    expect($this->team->accounts()->exists())->toBeFalse();
})->with([
    'sent as null' => [true],
    'left out' => [false],
]);

// R4: the initial balance defaults to zero.
test('without an initial balance both balances start at zero', function () {
    $owner = teamUser($this->team, TeamRole::Owner);
    $payload = ($this->payload)();
    unset($payload['initial_balance']);

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), $payload)
        ->assertSessionHasNoErrors();

    $account = $this->team->accounts()->sole();
    expect($account->initial_balance)->toBe('0.00')
        ->and($account->current_balance)->toBe('0.00');
});

// D-110: any account type can start below zero.
test('a negative initial balance is accepted and the current balance starts equal to it', function () {
    $owner = teamUser($this->team, TeamRole::Owner);

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), ($this->payload)(['initial_balance' => '-1500.50']))
        ->assertSessionHasNoErrors();

    $account = $this->team->accounts()->sole();
    expect($account->initial_balance)->toBe('-1500.50')
        ->and($account->current_balance)->toBe('-1500.50');
});

test('the currency is required and must be in the list', function (?string $currency, string $rule) {
    $owner = teamUser($this->team, TeamRole::Owner);

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), ($this->payload)(['currency' => $currency]))
        ->assertSessionHasErrors(['currency' => currencyError($rule)]);

    expect($this->team->accounts()->exists())->toBeFalse();
})->with([
    'missing' => [null, 'required'],
    'not in the list' => ['GBP', 'in'],
]);

/** The validation message Laravel builds for the currency field («El campo moneda …»). */
function currencyError(string $rule): string
{
    return __("validation.{$rule}", ['attribute' => __('validation.attributes.currency')]);
}

// D-111: unique within the team, ignoring case and counting archived accounts.
test('a repeated name is rejected on name', function (string $repeated, bool $archived) {
    $owner = teamUser($this->team, TeamRole::Owner);
    $existing = Account::factory()->create(['team_id' => $this->team->id, 'name' => 'Ahorro', 'archived' => $archived]);

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), ($this->payload)(['name' => $repeated]))
        ->assertSessionHasErrors(['name' => __('An account with this name already exists.')]);

    expect($this->team->accounts()->pluck('id')->all())->toBe([$existing->id]);
})->with([
    'other case' => ['AHORRO', false],
    'the other one is archived' => ['ahorro', true],
]);

// MC 2.7: only the Form Request rule reports name together with another field's error. Without
// it the invalid currency stops the request first, the index is never reached, and only
// currency comes back.
test('a repeated name is reported together with the other validation errors', function (bool $archived) {
    $owner = teamUser($this->team, TeamRole::Owner);
    Account::factory()->create(['team_id' => $this->team->id, 'name' => 'Ahorro', 'archived' => $archived]);

    $this->actingAs($owner)
        ->post(route('accounts.store', $this->team), ($this->payload)(['name' => 'AHORRO', 'currency' => 'GBP']))
        ->assertSessionHasErrors([
            'name' => __('An account with this name already exists.'),
            'currency' => currencyError('in'),
        ]);

    expect($this->team->accounts()->count())->toBe(1);
})->with([
    'the other one is active' => [false],
    'the other one is archived' => [true],
]);

// D-111, second layer: past the Form Request, the index rejects the name and
// ConstraintViolations turns it into the same error on name.
test('the action hits the unique index with a repeated name', function () {
    $owner = teamUser($this->team, TeamRole::Owner);
    $existing = Account::factory()->create(['team_id' => $this->team->id, 'name' => 'Ahorro']);

    $data = new CreateAccountData(
        name: 'aHoRrO',
        type: AccountType::Cash,
        currency: 'USD',
        initial_balance: '10.00',
        visibility: AccountVisibility::Team,
    );

    expect(fn () => app(CreateAccountAction::class)->execute($this->team, $owner, $data))
        ->toThrow(function (QueryException $exception) {
            expect($exception->getCode())->toBe('23505')
                ->and($exception->getPrevious()?->getMessage())->toContain('accounts_team_name_unique')
                ->and(ConstraintViolations::toValidationException($exception)?->errors())
                ->toBe(['name' => [__('An account with this name already exists.')]]);
        });

    expect($this->team->accounts()->pluck('id')->all())->toBe([$existing->id]);
});
