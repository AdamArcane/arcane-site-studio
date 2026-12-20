<?php

/*
| Paid plans are optional. They stay off until Stripe credentials
| (STRIPE_SECRET and STRIPE_WEBHOOK_SECRET) and at least one price are set.
| Amounts and currency come from the Stripe prices.
|
| The AI allowances and the Free-site badge apply only while Plus is for sale.
*/

return [
    // Preview account entitlements independently of payment integration. Off by default.
    'account_plans' => (bool) env('BILLING_ACCOUNT_PLANS', false),
    'provider' => env('BILLING_PROVIDER', 'stripe'),

    'ninja' => [
        'url' => env('INVOICE_NINJA_URL'),
        'token' => env('INVOICE_NINJA_API_TOKEN'),
        'portal_url' => env('INVOICE_NINJA_PORTAL_URL'),
        'webhook_token' => env('INVOICE_NINJA_WEBHOOK_TOKEN'),
        'sso_enabled' => (bool) env('INVOICE_NINJA_SSO_ENABLED', false),
        'sso_app' => env('INVOICE_NINJA_SSO_APP', 'studio'),
        'sso_secret' => env('INVOICE_NINJA_SSO_SECRET'),
        'checkout_enabled' => (bool) env('INVOICE_NINJA_CHECKOUT_ENABLED', false),
        'usd_currency_id' => env('INVOICE_NINJA_USD_CURRENCY_ID', '1'),
        'grace_days' => (int) env('INVOICE_NINJA_GRACE_DAYS', 7),
        'plans' => [
            'monthly' => env('INVOICE_NINJA_PLAN_MONTHLY'),
            'yearly' => env('INVOICE_NINJA_PLAN_YEARLY'),
        ],
    ],
    'prices' => [
        'monthly' => env('STRIPE_PRICE_MONTHLY'),
        'yearly' => env('STRIPE_PRICE_YEARLY'),
    ],

    // A billing portal configuration of this application's own, for a Stripe
    // account whose default portal serves something else.
    'portal_configuration' => env('STRIPE_PORTAL_CONFIGURATION'),

    // Website generations, page edits, single-field text suggestions, and messages to
    // the editor assistant. A message that changes the page also counts as an edit. Free is a one-time starter allowance
    // per account. Plus renews each calendar month (UTC) for each website.
    'ai' => [
        'free' => [
            'generation' => (int) env('AI_FREE_GENERATIONS', 1),
            'edit' => (int) env('AI_FREE_EDITS', 5),
            'rewrite' => (int) env('AI_FREE_REWRITES', 20),
            'message' => (int) env('AI_FREE_MESSAGES', 30),
        ],
        'plus' => [
            'generation' => (int) env('AI_PLUS_GENERATIONS', 5),
            'edit' => (int) env('AI_PLUS_EDITS', 100),
            'rewrite' => (int) env('AI_PLUS_REWRITES', 500),
            'message' => (int) env('AI_PLUS_MESSAGES', 300),
        ],
    ],

    // Image storage per website, in megabytes. Free and Plus differ only while
    // Plus is for sale; otherwise the Plus value applies. 0 means no limit.
    'storage' => [
        'free' => (int) env('STORAGE_FREE_MB', 500),
        'plus' => (int) env('STORAGE_PLUS_MB', 5000),
    ],

    // Confirmation emails to visitors, counted per account. Anyone can type any
    // address into a form, so these stay low.
    'confirmations' => [
        'per_day' => (int) env('CONFIRMATIONS_PER_DAY', 20),
        'per_month' => (int) env('CONFIRMATIONS_PER_MONTH', 200),
        'per_recipient_per_day' => 1,
    ],
];
