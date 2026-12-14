<?php

return [
    'domain' => env('PUBLISHING_DOMAIN'),
    'reserved_subdomains' => env('PUBLISHING_RESERVED_SUBDOMAINS', ''),

    // Custom domains stay off until owners have a hostname to point their DNS at.
    'custom_domain_target' => env('CUSTOM_DOMAIN_TARGET'),
    // "manual" when your web server issues certificates, or "cloudflare".
    'custom_domain_provider' => env('CUSTOM_DOMAIN_PROVIDER', 'manual'),
    'cloudflare' => [
        'token' => env('CLOUDFLARE_SAAS_TOKEN'),
        'zone' => env('CLOUDFLARE_ZONE_ID'),
    ],
];
