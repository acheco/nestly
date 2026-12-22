<?php

namespace App\Rules;

use App\Models\Team;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * D-111: an account name is unique within its team, ignoring case and counting archived
 * accounts. The unique index accounts_team_name_unique is the second layer; this rule reports
 * the error together with the other fields and before any write.
 */
final class UniqueAccountName implements ValidationRule
{
    public function __construct(
        private readonly Team $team,
        private readonly ?string $ignoreAccountId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $taken = $this->team->accounts()
            ->whereRaw('lower(name) = lower(?)', [$value])
            ->when($this->ignoreAccountId !== null, fn ($query) => $query->whereKeyNot($this->ignoreAccountId))
            ->exists();

        if ($taken) {
            $fail(__('An account with this name already exists.'));
        }
    }
}
