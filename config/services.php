<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'site_model' => env('OPENAI_SITE_MODEL', 'gpt-6.1-terra'),
        // Offered in Admin settings: current models that support the Responses API,
        // structured output, and low to high reasoning effort.
        'models' => [
            'gpt-6.3-astra' => 'GPT-6.3 Astra',
            'gpt-6.2-sol' => 'GPT-6.2 Sol',
            'gpt-6.1-terra' => 'GPT-6.1 Terra',
            'gpt-6-luna' => 'GPT-6 Luna',
        ],
        // Single-field suggestions use a cheaper model. Admin settings override both.
        'rewrite_model' => env('OPENAI_REWRITE_MODEL') ?: 'gpt-6-luna',
        // Reasoning effort for the first draft of a website: low, medium, or high.
        'site_effort' => env('OPENAI_SITE_EFFORT', 'medium'),
        // A second, cheaper pass that edits the draft for filler, repetition, and unsupported claims.
        'site_critique' => (bool) env('OPENAI_SITE_CRITIQUE', true),
    ],

    // Optional. Enables stock photos in the image picker and generated pages; photos are copied into the website's media library.
    'pexels' => [
        'key' => env('PEXELS_API_KEY'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
