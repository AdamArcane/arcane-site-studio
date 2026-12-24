<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('tracking is off unless the operator sets both values', function (?string $url, ?string $id) {
    config(['analytics.umami' => ['script_url' => $url, 'website_id' => $id]]);

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('umami', null));
})->with([
    'neither' => [null, null],
    'no website' => ['https://umami.example.com/script.js', null],
    'no script' => [null, 'website-id'],
]);

test('configured tracking reaches the sign-up and login pages', function (string $route) {
    config(['analytics.umami' => ['script_url' => 'https://umami.example.com/script.js', 'website_id' => 'website-id']]);

    $this->get(route($route))->assertInertia(fn (Assert $page) => $page
        ->where('umami.scriptUrl', 'https://umami.example.com/script.js')
        ->where('umami.websiteId', 'website-id'));
})->with(['login', 'register']);
