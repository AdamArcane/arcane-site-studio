<?php

/*
| Paid plans are optional. They stay off until Stripe credentials
| (STRIPE_SECRET and STRIPE_WEBHOOK_SECRET) and at least one price are set.
| Amounts and currency come from the Stripe prices.
*/

return [
    'prices' => [
        'monthly' => env('STRIPE_PRICE_MONTHLY'),
        'yearly' => env('STRIPE_PRICE_YEARLY'),
    ],

    // A billing portal configuration of this application's own, for a Stripe
    // account whose default portal serves something else.
    'portal_configuration' => env('STRIPE_PORTAL_CONFIGURATION'),
];
