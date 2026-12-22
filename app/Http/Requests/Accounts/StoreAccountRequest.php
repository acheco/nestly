<?php

namespace App\Http\Requests\Accounts;

use App\Enums\AccountType;
use App\Enums\AccountVisibility;
use App\Models\Team;
use App\Rules\UniqueAccountName;
use App\Support\Currencies;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    /**
     * Role checks happen in the controller with Gate::authorize, once the visibility is known.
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

        return [
            'name' => ['required', 'string', 'max:255', new UniqueAccountName($team)],
            'type' => ['required', Rule::enum(AccountType::class)],
            'currency' => ['required', 'string', Currencies::rule()],
            // D-110: any account can start below zero.
            'initial_balance' => ['nullable', 'numeric', 'decimal:0,2', 'min:-'.Money::MAX, 'max:'.Money::MAX],
            // R4: the form only shows it in family teams; missing means a team account.
            'visibility' => ['nullable', Rule::enum(AccountVisibility::class)],
        ];
    }
}
