<?php

return [
    'domain' => env('PUBLISHING_DOMAIN'),
    'reserved_subdomains' => env('PUBLISHING_RESERVED_SUBDOMAINS', ''),

    // Server HTML for published pages. Without Node or the built bundle, or with
    // PUBLISHED_RENDERER_NODE left empty, pages render in the visitor's browser.
    'renderer' => [
        'node' => env('PUBLISHED_RENDERER_NODE', 'node'),
        'bundle' => base_path('bootstrap/published/published-server.js'),
    ],

    // Custom domains stay off until owners have a hostname to point their DNS at.
    // Emails telling owners about new contact messages, counted per account.
    // Over a limit, messages still arrive in the inbox.
    'contact_notifications' => [
        'per_day' => (int) env('CONTACT_NOTIFICATIONS_PER_DAY', 50),
        'per_month' => (int) env('CONTACT_NOTIFICATIONS_PER_MONTH', 500),
    ],

    'custom_domain_target' => env('CUSTOM_DOMAIN_TARGET'),
    // "manual" when your web server issues certificates, or "cloudflare".
    'custom_domain_provider' => env('CUSTOM_DOMAIN_PROVIDER', 'manual'),
    'cloudflare' => [
        'token' => env('CLOUDFLARE_SAAS_TOKEN'),
        'zone' => env('CLOUDFLARE_ZONE_ID'),
    ],
];
