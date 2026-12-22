<?php

namespace App\Actions\Accounts;

use App\DTOs\Accounts\UpdateAccountData;
use App\Models\Account;
use App\Models\Team;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class UpdateAccountAction
{
    /**
     * Spec 002, R3 and R5. The role check (AccountPolicy::update) happens before, in the
     * controller. The visibility is not in UpdateAccountData, so it cannot change (D-110).
     *
     * @throws Throwable
     */
    public function execute(Team $team, string $accountId, UpdateAccountData $data): Account
    {
        return DB::transaction(function () use ($team, $accountId, $data) {
            // Locked before the "no transactions" check: every action that records a transaction
            // locks the account first, so none can slip in between the check and the write (D-078).
            // Not covered by tests: removing the lock keeps the suite green and only fails under load.
            $account = $team->accounts()->lockForUpdate()->findOrFail($accountId);

            // D-109: an archived account is frozen until it is unarchived.
            if ($account->archived) {
                throw ValidationException::withMessages([
                    'account' => __('An archived account cannot be edited. Reactivate the account first.'),
                ]);
            }

            // Resending the same value is not a change: 1000 and 1000.00 are the same amount.
            $balanceChanges = bccomp($data->initial_balance, $account->initial_balance, Money::SCALE) !== 0;
            $currencyChanges = $data->currency !== $account->currency;

            // D-084, D-110: currency and initial balance are fixed once the account has transactions,
            // transfer legs included (they are rows in transactions too).
            if (($balanceChanges || $currencyChanges) && $account->transactions()->exists()) {
                throw ValidationException::withMessages(array_filter([
                    'initial_balance' => $balanceChanges
                        ? __('The initial balance cannot change because the account already has transactions.')
                        : null,
                    'currency' => $currencyChanges
                        ? __('The currency cannot change because the account already has transactions.')
                        : null,
                ]));
            }

            $attributes = [
                'name' => $data->name,
                'type' => $data->type,
                'currency' => $data->currency,
            ];

            if ($balanceChanges) {
                // D-110: with no transactions, the current balance moves by the same difference in
                // the same write, so BalanceReconciler still finds initial + Σ transactions.
                $difference = bcsub($data->initial_balance, $account->initial_balance, Money::SCALE);

                $attributes['initial_balance'] = $data->initial_balance;
                $account->current_balance = bcadd($account->current_balance, $difference, Money::SCALE);
            }

            $account->fill($attributes)->save();

            return $account;
        });
    }
}
