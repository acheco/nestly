<?php

use App\Enums\CategoryKind;
use App\Enums\TeamRole;
use App\Enums\TransactionType;
use App\Models\Account;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

/*
 * D-073, D-105: someone who is not a member of the team in the URL gets a 404
 * from EnsureTeamMembership, the same answer as a team that does not exist. The
 * actor owns another team, so a role check that looked at the wrong team would
 * let them through.
 */

/**
 * Team routes under settings/teams/{team}.
 *
 * @return list<string>
 */
function foreignTeamSettingsRoutes(): array
{
    return [
        'teams.update',
        'teams.destroy',
        'teams.switch',
        'teams.leave',
        'teams.members.update',
        'teams.members.destroy',
        'teams.invitations.store',
        'teams.invitations.destroy',
    ];
}

/**
 * Team routes under {current_team}, plus the team settings page.
 *
 * @return list<string>
 */
function foreignTeamAppRoutes(): array
{
    return [
        'dashboard',
        'accounts.index',
        'accounts.store',
        'accounts.update',
        'teams.edit',
        'transactions.store',
        'transactions.update',
        'transactions.destroy',
        'transfers.store',
        'transfers.update',
        'transfers.destroy',
    ];
}

beforeEach(function () {
    Notification::fake();

    $this->actor = User::factory()->create();
    Team::factory()->create()->members()->attach($this->actor, ['role' => TeamRole::Owner->value]);

    $this->team = Team::factory()->create(['name' => 'Foreign team']);
    $this->teamOwner = teamUser($this->team, TeamRole::Owner);
    $this->teamMember = teamUser($this->team, TeamRole::Member);
    $this->invitation = TeamInvitation::factory()->create([
        'team_id' => $this->team->id,
        'invited_by' => $this->teamOwner->id,
    ]);
});

test('the owner of another team cannot write to a team they do not belong to', function (string $routeName) {
    $currentTeamId = $this->actor->fresh()->current_team_id;

    $this->actingAs($this->actor);

    $response = match ($routeName) {
        'teams.update' => $this->patch(route('teams.update', $this->team), ['name' => 'Hijacked']),
        'teams.destroy' => $this->delete(route('teams.destroy', $this->team), ['name' => $this->team->name]),
        'teams.switch' => $this->post(route('teams.switch', $this->team)),
        'teams.leave' => $this->delete(route('teams.leave', $this->team)),
        'teams.members.update' => $this->patch(route('teams.members.update', [$this->team, $this->teamMember]), ['role' => TeamRole::Admin->value]),
        'teams.members.destroy' => $this->delete(route('teams.members.destroy', [$this->team, $this->teamMember])),
        'teams.invitations.store' => $this->post(route('teams.invitations.store', $this->team), ['email' => 'someone@example.com', 'role' => TeamRole::Member->value]),
        'teams.invitations.destroy' => $this->delete(route('teams.invitations.destroy', [$this->team, $this->invitation])),
    };

    expect(Team::find($this->team->id)?->name)->toBe('Foreign team')
        ->and($this->teamMember->fresh()->teamRole($this->team))->toBe(TeamRole::Member)
        ->and($this->teamOwner->fresh()->teamRole($this->team))->toBe(TeamRole::Owner)
        ->and($this->actor->fresh()->belongsToTeam($this->team))->toBeFalse()
        ->and($this->actor->fresh()->current_team_id)->toBe($currentTeamId)
        ->and($this->team->invitations()->count())->toBe(1);

    $this->assertModelExists($this->invitation);
    Notification::assertNothingSent();

    $response->assertNotFound();
})->with(foreignTeamSettingsRoutes());

test('the owner of another team gets a 404 on its app routes', function (string $routeName) {
    $from = Account::factory()->create(['team_id' => $this->team->id, 'initial_balance' => '1000.00']);
    $to = Account::factory()->create(['team_id' => $this->team->id, 'initial_balance' => '1000.00']);
    $category = makeCategory($this->team, CategoryKind::Expense);
    $transaction = recordExpense($this->team, $from, $this->teamOwner, $category);
    $transferGroupId = recordTransfer($this->team, $this->teamOwner, $from, $to);

    // Valid payloads: without the membership check these requests would write to the foreign team.
    $transactionPayload = [
        'account_id' => $from->id,
        'category_id' => $category->id,
        'type' => TransactionType::Expense->value,
        'amount' => '50.00',
        'date' => '2026-09-15',
    ];
    $transferPayload = [
        'from_account_id' => $from->id,
        'to_account_id' => $to->id,
        'amount' => '50.00',
        'date' => '2026-09-15',
    ];

    $currentTeamId = $this->actor->fresh()->current_team_id;

    $this->actingAs($this->actor);

    $response = match ($routeName) {
        'dashboard' => $this->get(route('dashboard', $this->team)),
        'accounts.index' => $this->get(route('accounts.index', $this->team)),
        'accounts.store' => $this->post(route('accounts.store', $this->team), [
            'name' => 'Hijacked account',
            'type' => 'savings',
            'currency' => 'EUR',
            'initial_balance' => '10.00',
            'visibility' => 'team',
        ]),
        'accounts.update' => $this->patch(route('accounts.update', [$this->team, $from]), [
            'name' => 'Hijacked account',
            'type' => 'savings',
            'currency' => 'DOP',
            'initial_balance' => '1000.00',
        ]),
        'teams.edit' => $this->get(route('teams.edit', $this->team)),
        'transactions.store' => $this->post(route('transactions.store', $this->team), $transactionPayload),
        'transactions.update' => $this->patch(route('transactions.update', [$this->team, $transaction]), $transactionPayload),
        'transactions.destroy' => $this->delete(route('transactions.destroy', [$this->team, $transaction])),
        'transfers.store' => $this->post(route('transfers.store', $this->team), $transferPayload),
        'transfers.update' => $this->patch(route('transfers.update', [$this->team, $transferGroupId]), $transferPayload),
        'transfers.destroy' => $this->delete(route('transfers.destroy', [$this->team, $transferGroupId])),
    };

    // 100.00 expense and 100.00 transfer out of $from; 100.00 transfer into $to.
    expect($from->fresh()->current_balance)->toBe('800.00')
        ->and($to->fresh()->current_balance)->toBe('1100.00')
        ->and(Transaction::where('team_id', $this->team->id)->count())->toBe(3)
        ->and($transaction->fresh()->amount)->toBe('100.00')
        ->and(Account::where('team_id', $this->team->id)->count())->toBe(2)
        ->and($from->fresh()->name)->toBe($from->name)
        ->and($this->actor->fresh()->current_team_id)->toBe($currentTeamId);

    $response->assertNotFound();
})->with(foreignTeamAppRoutes());

test('every team route is covered by the foreign team tests', function () {
    $teamRoutes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('current_team', $route->parameterNames(), true)
            || in_array('team', $route->parameterNames(), true))
        ->map(fn (RoutingRoute $route): ?string => $route->getName())
        ->sort()
        ->values()
        ->all();

    $covered = collect([...foreignTeamSettingsRoutes(), ...foreignTeamAppRoutes()])->sort()->values()->all();

    expect($teamRoutes)->toBe($covered);
});
