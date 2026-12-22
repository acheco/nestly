<?php

namespace App\DTOs\Accounts;

use App\Enums\AccountType;

/**
 * No visibility and no owner: an account's visibility cannot change (D-110), so the action
 * has no way to write it.
 */
final readonly class UpdateAccountData
{
    /**
     * @param  numeric-string  $initial_balance
     */
    public function __construct(
        public string $name,
        public AccountType $type,
        public string $currency,
        public string $initial_balance,
    ) {}
}
