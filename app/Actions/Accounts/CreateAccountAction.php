<?php

namespace App\Actions\Accounts;

use App\DTOs\Accounts\CreateAccountData;
use App\Enums\AccountVisibility;
use App\Models\Account;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class CreateAccountAction
{
    /**
     * Spec 002, R4. The role check (AccountPolicy::create) happens before, in the controller;
     * this applies the business rules.
     *
     * @throws Throwable
     */
    public function execute(Team $team, User $user, CreateAccountData $data): Account
    {
        $isPrivate = $data->visibility === AccountVisibility::Private;

        // D-013, D-014: a business rule, not an authorization one, so it is a 422 here.
        if ($isPrivate && $team->is_personal) {
            throw ValidationException::withMessages([
                'visibility' => __('Private accounts cannot be created in a personal team.'),
            ]);
        }

        // The unique index accounts_team_name_unique is the last check on the name (D-111);
        // ConstraintViolations turns its violation into a 422 on name.
        return DB::transaction(fn () => Account::create([
            'team_id' => $team->id,
            'name' => $data->name,
            'type' => $data->type,
            'currency' => $data->currency,
            // current_balance starts equal to it (Account::creating).
            'initial_balance' => $data->initial_balance,
            'visibility' => $data->visibility,
            'owner_id' => $isPrivate ? $user->id : null,
        ]));
    }
}
