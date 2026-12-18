<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Supported currencies (D-084)
    |--------------------------------------------------------------------------
    |
    | ISO 4217 codes an account, a budget or a team can use. Only currencies
    | with 2 decimals: amounts are decimal(14,2) handled at Money::SCALE.
    | Supporting one more is adding a line here.
    |
    */

    'currencies' => [
        'DOP',
        'USD',
        'EUR',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default currency
    |--------------------------------------------------------------------------
    |
    | The currency new teams start with. It must be one of the currencies
    | above; the app refuses to boot otherwise (Currencies::assertConfigured).
    |
    */

    'default_currency' => env('NESTLY_DEFAULT_CURRENCY', 'DOP'),

];
