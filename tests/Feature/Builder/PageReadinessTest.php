<?php

use App\Models\User;
use App\SiteDesign\PageTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists what still looks unfinished in a draft', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $page = $site->pages()->create([
        'title' => 'Home', 'slug' => 'home',
        'content' => PageTemplates::document('portfolio', 'Studio'),
    ]);

    $issues = $this->actingAs($owner)->getJson(route('pages.checks', [$site, $page]))->assertOk()->json('issues');

    expect(collect($issues)->pluck('message')->implode(' '))
        ->toContain('Hero: replace the example text')
        ->toContain('Gallery: add photos')
        ->toContain('search description');
});

it('accepts finished copy and flags links to missing pages', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $page = $site->pages()->create([
        'title' => 'Home', 'slug' => 'home', 'seo_description' => 'Bread baked daily.',
        'content' => ['root' => [], 'content' => [['type' => 'Hero', 'props' => [
            'id' => 'hero', 'heading' => 'Studio', 'body' => 'Bread baked daily.',
            'linkLabel' => 'Prices', 'linkUrl' => '/prices',
        ]]]],
    ]);

    $this->actingAs($owner)->getJson(route('pages.checks', [$site, $page]))
        ->assertOk()
        ->assertExactJson(['issues' => [
            ['blockId' => 'hero', 'message' => 'Hero: a link points to /prices, which is not a page on this website.'],
        ]]);
});

it('keeps checks private to the owner', function () {
    $site = User::factory()->create()->sites()->create(['name' => 'Studio']);
    $page = $site->pages()->create(['title' => 'Home', 'slug' => 'home', 'content' => ['root' => [], 'content' => []]]);

    $this->actingAs(User::factory()->create())->getJson(route('pages.checks', [$site, $page]))->assertNotFound();
});
