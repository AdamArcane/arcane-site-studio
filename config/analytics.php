<?php

return [
    // Visit counts are on unless an operator turns them off.
    'enabled' => (bool) env('ANALYTICS_ENABLED', true),

    // Days of history an owner can see. Counts are kept for the longer period
    // so a website that upgrades sees its earlier days. 0 means 365 for both.
    'free_days' => (int) env('ANALYTICS_FREE_DAYS', 30),
    'plus_days' => (int) env('ANALYTICS_PLUS_DAYS', 365),

    // Behind a proxy that does not set trusted proxies, name the header that
    // carries the visitor's address, such as CF-Connecting-IP. The address is
    // only hashed to tell one day's visitors apart and is never stored.
    'ip_header' => env('ANALYTICS_IP_HEADER'),

    // Optional Umami tracking of the sign-up and login pages, for the operator of
    // this installation. Off unless both are set. Separate from visit counts.
    'umami' => [
        'script_url' => env('UMAMI_SCRIPT_URL'),
        'website_id' => env('UMAMI_WEBSITE_ID'),
    ],
];
