<?php

use App\Actions\Accounts\BalanceReconciler;
use App\Actions\Accounts\UpdateAccountAction;
use App\DTOs\Accounts\UpdateAccountData;
use App\Enums\AccountType;
use App\Enums\AccountVisibility;
use App\Enums\TeamRole;
use App\Models\Account;
use App\Models\Team;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/*
| Spec 002, R3 and R5: PATCH accounts/{account}. The account starts as «Cuenta Popular», checking,
| DOP, 1000.00; the change payload differs in every field and from every default.
*/

beforeEach(function () {
    $this->team = Team::factory()->create(['currency' => 'DOP']);
    $this->owner = teamUser($this->team, TeamRole::Owner);
    $this->member = teamUser($this->team, TeamRole::Member);

    $this->account = Account::factory()->create([
        'team_id' => $this->team->id,
        'name' => 'Cuenta Popular',
        'type' => AccountType::Checking,
        'currency' => 'DOP',
        'initial_balance' => '1000.00',
    ]);

    $this->payload = fn (array $overrides = []): array => array_merge([
        'name' => 'Cuenta Popular USD',
        'type' => AccountType::Savings->value,
        'currency' => 'USD',
        'initial_balance' => '2500.75',
    ], $overrides);

    // Every column the edit could touch, to prove an error left the row as it was.
    $this->snapshot = fn (Account $account): array => Account::query()->whereKey($account->id)->firstOrFail()
        ->only(['name', 'type', 'currency', 'initial_balance', 'current_balance', 'visibility', 'owner_id', 'archived']);
});

test('owners and admins edit every field of a team account without transactions', function (TeamRole $role) {
    $user = $role === TeamRole::Owner ? $this->owner : teamUser($this->team, $role);

    $this->actingAs($user)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)())
        ->assertRedirect(route('accounts.index', $this->team))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('Account updated.')]);

    $account = $this->account->fresh();
    expect($account->name)->toBe('Cuenta Popular USD')
        ->and($account->type)->toBe(AccountType::Savings)
        ->and($account->currency)->toBe('USD')
        ->and($account->initial_balance)->toBe('2500.75')
        ->and($account->current_balance)->toBe('2500.75');
})->with([
    'owner' => [TeamRole::Owner],
    'admin' => [TeamRole::Admin],
]);

test('members and viewers cannot edit a team account', function (TeamRole $role) {
    $user = $role === TeamRole::Member ? $this->member : teamUser($this->team, $role);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($user)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)())
        ->assertForbidden();

    expect(($this->snapshot)($this->account))->toBe($before);
})->with([
    'member' => [TeamRole::Member],
    'viewer' => [TeamRole::Viewer],
]);

test('the owner of a private account edits it', function () {
    $private = Account::factory()->private()->create([
        'team_id' => $this->team->id,
        'owner_id' => $this->member->id,
        'name' => 'Ahorro personal',
        'currency' => 'DOP',
    ]);

    $this->actingAs($this->member)
        ->patch(route('accounts.update', [$this->team, $private]), ($this->payload)())
        ->assertSessionHasNoErrors();

    expect($private->fresh()->name)->toBe('Cuenta Popular USD');
});

// D-011, D-012: not even the team owner manages someone else's private account.
test('nobody but its owner edits a private account, not even the team owner', function (TeamRole $role) {
    $private = Account::factory()->private()->create([
        'team_id' => $this->team->id,
        'owner_id' => $this->member->id,
        'name' => 'Ahorro personal',
    ]);
    $user = match ($role) {
        TeamRole::Owner => $this->owner,
        default => teamUser($this->team, $role),
    };
    $before = ($this->snapshot)($private);

    $this->actingAs($user)
        ->patch(route('accounts.update', [$this->team, $private]), ($this->payload)())
        ->assertForbidden();

    expect(($this->snapshot)($private))->toBe($before);
})->with([
    'team owner' => [TeamRole::Owner],
    'admin' => [TeamRole::Admin],
    'another member' => [TeamRole::Member],
]);

// D-110: name and type change even when the account has transactions.
test('name and type change on an account with transactions', function () {
    recordExpense($this->team, $this->account, $this->member);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)([
            'currency' => 'DOP',
            'initial_balance' => '1000.00',
        ]))
        ->assertSessionHasNoErrors();

    $account = $this->account->fresh();
    expect($account->name)->toBe('Cuenta Popular USD')
        ->and($account->type)->toBe(AccountType::Savings)
        ->and($account->current_balance)->toBe('900.00');
});

/**
 * Gives the account a transaction of the given kind: a plain expense, or only the income leg of
 * a transfer (a transfer leg counts as a transaction too).
 */
function giveTransactions(string $kind, Team $team, Account $account, $creator): void
{
    if ($kind === 'expense') {
        recordExpense($team, $account, $creator);

        return;
    }

    $source = Account::factory()->create(['team_id' => $team->id, 'currency' => 'DOP', 'initial_balance' => '500.00']);
    recordTransfer($team, $creator, $source, $account);
}

test('with transactions the initial balance cannot change', function (string $kind) {
    giveTransactions($kind, $this->team, $this->account, $this->member);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['currency' => 'DOP']))
        ->assertSessionHasErrors([
            'initial_balance' => __('The initial balance cannot change because the account already has transactions.'),
        ]);

    expect(($this->snapshot)($this->account))->toBe($before);
})->with(['an expense' => ['expense'], 'only a transfer leg' => ['transfer']]);

test('with transactions the currency cannot change', function (string $kind) {
    giveTransactions($kind, $this->team, $this->account, $this->member);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['initial_balance' => '1000.00']))
        ->assertSessionHasErrors([
            'currency' => __('The currency cannot change because the account already has transactions.'),
        ]);

    expect(($this->snapshot)($this->account))->toBe($before);
})->with(['an expense' => ['expense'], 'only a transfer leg' => ['transfer']]);

test('with transactions changing both currency and initial balance reports both errors', function () {
    recordExpense($this->team, $this->account, $this->member);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)())
        ->assertSessionHasErrors([
            'initial_balance' => __('The initial balance cannot change because the account already has transactions.'),
            'currency' => __('The currency cannot change because the account already has transactions.'),
        ]);

    expect(($this->snapshot)($this->account))->toBe($before);
});

// D-110 (note of 2026-12-22): resending the same values is not a change. Amounts compare with BCMath.
test('with transactions the same currency and initial balance are accepted', function () {
    recordExpense($this->team, $this->account, $this->member);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)([
            'currency' => 'DOP',
            'initial_balance' => '1000',
        ]))
        ->assertSessionHasNoErrors();

    $account = $this->account->fresh();
    expect($account->name)->toBe('Cuenta Popular USD')
        ->and($account->initial_balance)->toBe('1000.00')
        ->and($account->current_balance)->toBe('900.00');
});

// D-110: without transactions both balances move together, so reconciliation stays clean.
test('without transactions the initial balance moves both balances and reconciliation stays clean', function () {
    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['initial_balance' => '-350.40']))
        ->assertSessionHasNoErrors();

    $account = $this->account->fresh();
    expect($account->initial_balance)->toBe('-350.40')
        ->and($account->current_balance)->toBe('-350.40')
        ->and(app(BalanceReconciler::class)->check($this->team)->isClean())->toBeTrue();
});

// D-110: the visibility cannot change. The request has no such field, so it is ignored.
test('the visibility and the owner are ignored', function () {
    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)([
            'visibility' => AccountVisibility::Private->value,
            'owner_id' => $this->owner->id,
        ]))
        ->assertSessionHasNoErrors();

    $account = $this->account->fresh();
    expect($account->name)->toBe('Cuenta Popular USD')
        ->and($account->visibility)->toBe(AccountVisibility::Team)
        ->and($account->owner_id)->toBeNull();
});

// D-109: unarchive first.
test('an archived account cannot be edited', function () {
    $this->account->forceFill(['archived' => true])->save();
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)())
        ->assertSessionHasErrors([
            'account' => __('An archived account cannot be edited. Reactivate the account first.'),
        ]);

    expect(($this->snapshot)($this->account))->toBe($before);
});

// D-111: the account's own name never collides with itself, not even in another case.
test('an account keeps its own name', function () {
    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['name' => 'CUENTA POPULAR']))
        ->assertSessionHasNoErrors();

    expect($this->account->fresh()->name)->toBe('CUENTA POPULAR');
});

test('an account cannot take the name of another account in the team', function () {
    Account::factory()->archived()->create(['team_id' => $this->team->id, 'name' => 'Efectivo casa']);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['name' => 'efectivo CASA']))
        ->assertSessionHasErrors(['name' => __('An account with this name already exists.')]);

    expect(($this->snapshot)($this->account))->toBe($before);
});

test('a currency outside the list is rejected', function () {
    $before = ($this->snapshot)($this->account);

    $this->actingAs($this->owner)
        ->patch(route('accounts.update', [$this->team, $this->account]), ($this->payload)(['currency' => 'GBP']))
        ->assertSessionHasErrors([
            'currency' => __('validation.in', ['attribute' => __('validation.attributes.currency')]),
        ]);

    expect(($this->snapshot)($this->account))->toBe($before);
});

// D-073: the actor owns the other team, so a role check alone could not hide a missing team filter.
test('an account of another team is a 404', function () {
    $otherTeam = Team::factory()->create();
    $otherOwner = teamUser($otherTeam, TeamRole::Owner);
    $before = ($this->snapshot)($this->account);

    $this->actingAs($otherOwner)
        ->patch(route('accounts.update', [$otherTeam, $this->account]), ($this->payload)())
        ->assertNotFound();

    expect(($this->snapshot)($this->account))->toBe($before);
});

test('the action only finds accounts of the given team', function () {
    $otherTeam = Team::factory()->create();
    $before = ($this->snapshot)($this->account);

    $data = new UpdateAccountData(
        name: 'Robada',
        type: AccountType::Cash,
        currency: 'EUR',
        initial_balance: '1.00',
    );

    expect(fn () => app(UpdateAccountAction::class)->execute($otherTeam, $this->account->id, $data))
        ->toThrow(ModelNotFoundException::class);

    expect(($this->snapshot)($this->account))->toBe($before);
});
