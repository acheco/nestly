<?php

namespace App\Http\Requests\Accounts;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Team;
use App\Rules\UniqueAccountName;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * No visibility and no owner_id rules: D-110 forbids changing the visibility, and a field
 * without a rule never reaches validated(), so the action cannot receive it.
 */
class UpdateAccountRequest extends FormRequest
{
    /**
     * Role checks happen in the controller with Gate::authorize.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Team $team */
        $team = $this->route('current_team');
        /** @var Account $account */
        $account = $this->route('account');

        return [
            'name' => ['required', 'string', 'max:255', new UniqueAccountName($team, $account->id)],
            'type' => ['required', Rule::enum(AccountType::class)],
            'currency' => ['required', 'string', Currencies::rule()],
            'initial_balance' => ['required', 'numeric', 'decimal:0,2', 'min:-'.Money::MAX, 'max:'.Money::MAX],
        ];
    }
}
