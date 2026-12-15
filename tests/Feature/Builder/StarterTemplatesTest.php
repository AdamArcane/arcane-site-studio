<?php

use App\Models\User;
use App\Rules\PuckDocument;
use App\SiteDesign\SampleImages;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\StarterTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
});

it('creates a website with the template pages, look and shared header', function (string $type) {
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Harbor Roofing', 'template' => $type])
        ->assertRedirect();

    $site = $this->owner->sites()->sole();
    $expected = StarterTemplates::pages($type, 'Harbor Roofing', fn (string $style) => $style);

    expect($site->theme)->toEqual(StarterTemplates::TYPES[$type]['theme'])
        ->and($site->chrome['showNavigation'])->toBeTrue()
        ->and($site->pages()->oldest('id')->pluck('slug')->all())->toBe(array_column($expected, 'slug'))
        ->and($site->pages()->oldest('id')->first()->slug)->toBe('home');

    foreach ($site->pages as $page) {
        Validator::validate(['document' => $page->content], ['document' => [new PuckDocument($site)]]);
    }

    // Image slots start filled with the website's own sample images, once per style.
    $images = $site->images()->get();
    expect($images->count())->toBeGreaterThan(0)
        ->and($images->pluck('name')->unique()->count())->toBe($images->count())
        ->and($images->pluck('name')->diff(SampleImages::STYLES)->isEmpty())->toBeTrue();
})->with(array_keys(StarterTemplates::TYPES));

it('only links to pages and uses themes the product supports', function (string $type) {
    $pages = StarterTemplates::pages($type, 'Test', fn (string $style) => 'image-'.$style);
    $slugs = array_map(fn (array $page) => '/'.$page['slug'], $pages);

    foreach ($pages as $page) {
        foreach ($page['content'] as $block) {
            foreach (['linkUrl', 'secondaryUrl'] as $key) {
                $url = $block['props'][$key] ?? null;
                if ($url !== null) {
                    expect($slugs)->toContain($url);
                }
            }
        }
    }

    $theme = StarterTemplates::TYPES[$type]['theme'];
    expect(SiteDesign::FONTS)->toContain($theme['headingFont'], $theme['bodyFont'])
        ->and(SiteDesign::RADII)->toContain($theme['radius'])
        ->and(SiteDesign::RHYTHMS)->toContain($theme['rhythm']);
})->with(array_keys(StarterTemplates::TYPES));

it('keeps a blank website one page without images and rejects unknown templates', function () {
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Plain'])->assertRedirect();
    $site = $this->owner->sites()->sole();
    expect($site->pages()->count())->toBe(1)->and($site->images()->count())->toBe(0)->and($site->theme)->toBeNull();

    $this->actingAs($this->owner)->postJson(route('sites.store'), ['name' => 'Other', 'template' => 'spaceship'])
        ->assertUnprocessable()->assertJsonValidationErrors('template');
    expect($this->owner->sites()->count())->toBe(1);
});

it('lists the template choices on the dashboard', function () {
    $this->actingAs($this->owner)->get(route('dashboard'))->assertInertia(
        fn ($page) => $page->has('templates', count(StarterTemplates::TYPES)),
    );
});
