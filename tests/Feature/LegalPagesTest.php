<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('publishes nothing until the operator supplies documents', function (string $route) {
    config(['legal.path' => null]);

    $this->get(route($route))->assertNotFound();
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('legalPages', false));
})->with(['terms', 'privacy']);

it('serves the configured documents to guests and links to them', function () {
    config(['legal.path' => 'legal/arcanetech']);

    $this->get(route('terms'))->assertOk()->assertSee('<h1>Terms of Service</h1>', false)->assertSee('href="/privacy"', false);
    $this->get(route('privacy'))->assertOk()->assertSee('<h1>Privacy Policy</h1>', false)->assertSee('href="/terms"', false);
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('legalPages', true));
});

it('strips raw HTML and needs both documents', function () {
    $directory = storage_path('framework/testing/legal');
    File::ensureDirectoryExists($directory);
    File::put("{$directory}/terms.md", "# Terms\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1))");
    File::delete("{$directory}/privacy.md");
    config(['legal.path' => $directory]);

    $this->get(route('terms'))->assertNotFound();

    File::put("{$directory}/privacy.md", '# Privacy');
    $this->get(route('terms'))->assertOk()->assertDontSee('<script>alert', false)->assertDontSee('javascript:', false);
    File::deleteDirectory($directory);
});
