<?php

// database/factories/BudgetFactory.php

namespace Database\Factories;

use App\Enums\BudgetPeriod;
use App\Models\Budget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Budget>
 */
class BudgetFactory extends Factory
{
    public function definition(): array
    {
        return [
            // Spec 002, R11 (D-084): the column has no default, like accounts.currency.
            'currency' => config('nestly.default_currency'),
            'limit_amount' => 5000.00,
            'period' => BudgetPeriod::Monthly,
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
            'rollover' => false,
        ];
    }
}
