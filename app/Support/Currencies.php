<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use RuntimeException;

final class Currencies
{
    /**
     * Spec 002, R1: a default currency outside the supported list stops the app at boot,
     * never in the middle of a request.
     */
    public static function assertConfigured(): void
    {
        /** @var list<string> $supported */
        $supported = config('nestly.currencies');
        $default = config('nestly.default_currency');

        if (! in_array($default, $supported, true)) {
            throw new RuntimeException(sprintf(
                'NESTLY_DEFAULT_CURRENCY "%s" must be one of the supported currencies (nestly.currencies): %s.',
                is_scalar($default) ? (string) $default : get_debug_type($default),
                implode(', ', $supported),
            ));
        }
    }

    /**
     * Spec 002, R1: the shared validation rule for every currency a request receives. It reads
     * the config on each call, so the list in use is always the configured one.
     */
    public static function rule(): In
    {
        /** @var list<string> $supported */
        $supported = config('nestly.currencies');

        return Rule::in($supported);
    }
}
