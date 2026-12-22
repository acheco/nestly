<?php

namespace App\DTOs\Accounts;

use App\Enums\AccountType;
use App\Enums\AccountVisibility;

final readonly class CreateAccountData
{
    /**
     * @param  numeric-string  $initial_balance
     */
    public function __construct(
        public string $name,
        public AccountType $type,
        public string $currency,
        public string $initial_balance,
        public AccountVisibility $visibility,
    ) {}
}
