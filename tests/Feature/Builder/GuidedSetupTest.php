<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Crumb']);
    $this->site = $this->owner->sites()->sole();
    $this->answers = [
        'purpose' => 'work',
        'description' => 'A family bakery making sourdough and cakes.',
        'offerings' => "- Sourdough\nCelebration cakes\n",
        'goal' => 'call',
        'phone' => '0113 496 0000',
        'pages' => ['services', 'contact'],
        'theme' => [
            'accent' => '#2f6f4f', 'surface' => '#f6f8f3', 'headingFont' => 'playfair',
            'bodyFont' => 'dm-sans', 'radius' => 'soft', 'rhythm' => 'alternate',
        ],
    ];
});

it('builds private pages from the answers', function () {
    $this->get(route('site-setup.show', $this->site))->assertInertia(fn (Assert $view) => $view->component('sites/setup'));
    $this->post(route('site-setup.store', $this->site), $this->answers)->assertRedirect(route('sites.show', $this->site));

    $site = $this->site->refresh();
    $pages = $site->pages()->oldest('id')->get();
    $home = collect($pages->first()->content['content']);

    expect($pages->pluck('slug')->all())->toBe(['home', 'services', 'contact'])
        ->and($home->pluck('type')->all())->toBe(['Hero', 'ClickToCall', 'Services', 'ContactForm'])
        ->and($home->firstWhere('type', 'Hero')['props']['linkUrl'])->toBe('/contact')
        ->and(array_column($home->firstWhere('type', 'Services')['props']['items'], 'title'))->toBe(['Sourdough', 'Celebration cakes'])
        ->and($site->theme['accent'])->toBe('#2f6f4f')
        ->and($site->chrome['phone'])->toBe('0113 496 0000')
        ->and($site->website_brief)->toContain('family bakery')
        ->and($site->live_publication_id)->toBeNull()
        ->and($pages->pluck('seo_description')->filter())->toHaveCount(3);
    foreach ($pages as $page) {
        $this->get(route('pages.edit', [$site, $page]))->assertOk();
    }

    // Only the sample artwork and the unfilled search descriptions remain to finish.
    $messages = collect($this->getJson(route('pages.checks', [$site, $pages->first()]))->json('issues'))->pluck('message');
    expect($messages->all())->toBe(['Hero: swap the sample artwork for your own photo.']);
});

it('words the pages for a family website', function () {
    $this->post(route('site-setup.store', $this->site), [
        'purpose' => 'family', 'goal' => 'browse', 'pages' => ['services', 'portfolio'],
    ] + $this->answers)->assertSessionHasNoErrors();

    $pages = $this->site->pages()->oldest('id')->get();
    expect($pages->pluck('title')->all())->toBe(['Home', 'Highlights', 'Photos'])
        ->and($pages->first()->content['content'][0]['props']['linkUrl'])->toBe('/highlights')
        ->and(array_column($pages[1]->content['content'], 'type'))->not->toContain('Faq')
        ->and($this->site->refresh()->website_details['kind'])->toBe('Personal');
});

it('never replaces work the owner has already done', function () {
    $this->site->pages()->sole()->increment('draft_version');

    $this->get(route('site-setup.show', $this->site))->assertRedirect(route('sites.show', $this->site));
    $this->post(route('site-setup.store', $this->site), $this->answers)->assertRedirect(route('sites.show', $this->site));

    expect($this->site->pages()->count())->toBe(1)->and($this->site->refresh()->theme)->toBeNull();
});

it('requires a phone number when visitors should call', function () {
    $this->post(route('site-setup.store', $this->site), ['phone' => ''] + $this->answers)->assertSessionHasErrors('phone');
});

it('is private to the owner', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('site-setup.show', $this->site))->assertNotFound();
    $this->post(route('site-setup.store', $this->site), $this->answers)->assertNotFound();
});
