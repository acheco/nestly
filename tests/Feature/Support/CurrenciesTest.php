<?php

use App\Providers\AppServiceProvider;
use App\Support\Currencies;

/*
| Spec 002, R1: the supported currencies and the default one live in config/nestly.php.
| A default outside the list must stop the app at boot, not fail later in a request.
*/

test('a default currency outside the supported list stops the app at boot', function () {
    config(['nestly.default_currency' => 'XYZ']);

    expect(fn () => (new AppServiceProvider(app()))->boot())
        ->toThrow(RuntimeException::class, 'NESTLY_DEFAULT_CURRENCY "XYZ" must be one of the supported currencies (nestly.currencies): DOP, USD, EUR.');
});

test('the default configuration is valid', function () {
    Currencies::assertConfigured();

    expect(config('nestly.default_currency'))->toBe('DOP')
        ->and(config('nestly.currencies'))->toContain('DOP');
});
