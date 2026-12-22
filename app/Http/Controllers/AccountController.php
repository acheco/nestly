<?php

namespace App\Http\Controllers;

use App\Actions\Accounts\CreateAccountAction;
use App\Actions\Accounts\UpdateAccountAction;
use App\DTOs\Accounts\CreateAccountData;
use App\DTOs\Accounts\UpdateAccountData;
use App\Enums\AccountType;
use App\Enums\AccountVisibility;
use App\Http\Requests\Accounts\StoreAccountRequest;
use App\Http\Requests\Accounts\UpdateAccountRequest;
use App\Http\Resources\AccountResource;
use App\Models\Account;
use App\Models\Team;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, Team $current_team): Response
    {
        // Loaded first so every teamRole() call in this request, the gate included, reuses it.
        $request->user()->load('teamMemberships');
        Gate::authorize('viewAny', [Account::class, $current_team]);

        $accounts = $current_team->accounts()->with('owner:id,name')->orderBy('archived')->orderBy('name')->get();

        return Inertia::render('accounts/Index', [
            'accounts' => AccountResource::collection($accounts)->resolve(),
            'currency' => $current_team->currency,
            'can' => [
                'createTeamAccount' => Gate::allows('create', [Account::class, $current_team, AccountVisibility::Team]),
                // Not a policy rule: a personal team simply has no private accounts (ERD §4.3.8).
                'createPrivateAccount' => ! $current_team->is_personal
                    && Gate::allows('create', [Account::class, $current_team, AccountVisibility::Private]),
            ],
        ]);
    }

    public function store(StoreAccountRequest $request, Team $current_team, CreateAccountAction $createAccount): RedirectResponse
    {
        $validated = $request->validated();
        $visibility = AccountVisibility::from($validated['visibility'] ?? AccountVisibility::Team->value);

        Gate::authorize('create', [Account::class, $current_team, $visibility]);

        $createAccount->execute($current_team, $request->user(), new CreateAccountData(
            name: $validated['name'],
            type: AccountType::from($validated['type']),
            currency: $validated['currency'],
            initial_balance: Money::fromInput($validated['initial_balance'] ?? '0.00'),
            visibility: $visibility,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account created.')]);

        return to_route('accounts.index', ['current_team' => $current_team->slug]);
    }

    public function update(UpdateAccountRequest $request, Team $current_team, Account $account, UpdateAccountAction $updateAccount): RedirectResponse
    {
        // $account comes through $current_team->accounts() (scopeBindings on the route): an account
        // of another team is a 404.
        Gate::authorize('update', $account);

        $validated = $request->validated();

        $updateAccount->execute($current_team, $account->id, new UpdateAccountData(
            name: $validated['name'],
            type: AccountType::from($validated['type']),
            currency: $validated['currency'],
            initial_balance: Money::fromInput($validated['initial_balance']),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Account updated.')]);

        return to_route('accounts.index', ['current_team' => $current_team->slug]);
    }
}
