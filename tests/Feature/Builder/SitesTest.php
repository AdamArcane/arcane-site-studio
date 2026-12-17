<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('manages websites and pages through the authenticated dashboard', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create()->sites()->create(['name' => 'Hidden site']);
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $homepage = $site->pages()->sole();
    expect($homepage->slug)->toBe('home');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $view) => $view
        ->component('dashboard')
        ->has('sites.data', 1)
        ->where('sites.data.0.id', $site->id)
        ->where('sites.data.0.pages_count', 1));

    $this->get(route('sites.show', $site))->assertInertia(fn (Assert $view) => $view
        ->component('sites/show')
        ->where('site.name', 'Studio North')
        ->where('pages.data.0.id', $homepage->id));

    $this->get(route('sites.settings', $site))->assertInertia(fn (Assert $view) => $view
        ->component('sites/settings')
        ->where('site.name', 'Studio North'));

    $this->put(route('sites.update', $site), ['name' => 'Studio South'])
        ->assertRedirect(route('sites.settings', $site));

    $this->post(route('pages.store', $site), ['title' => 'About', 'slug' => 'home'])
        ->assertSessionHasErrors('slug');
    $creation = $this->post(route('pages.store', $site), ['title' => 'About', 'slug' => 'about']);
    $page = $site->pages()->where('slug', 'about')->sole();
    $creation->assertRedirect(route('pages.edit', [$site, $page]));
    $this->get(route('pages.edit', [$site, $page]))->assertInertia(fn (Assert $view) => $view
        ->component('builder/edit')
        ->where('page.title', 'About')
        ->where('document.content', []));
    // Saving settings returns to wherever they were saved from.
    $this->from(route('pages.edit', [$site, $page]))
        ->put(route('pages.update', [$site, $page]), ['title' => 'Our story', 'slug' => 'our-story'])
        ->assertRedirect(route('pages.edit', [$site, $page]));
    $this->from(route('sites.show', $site))
        ->put(route('pages.update', [$site, $page]), ['title' => 'Our story', 'slug' => 'our-story'])
        ->assertRedirect(route('sites.show', $site));
    expect($site->refresh()->name)->toBe('Studio South')
        ->and($page->refresh()->slug)->toBe('our-story');

    $this->from(route('sites.show', $site))->delete(route('pages.destroy', [$site, $page]))->assertRedirect(route('sites.show', $site));
    $this->assertModelMissing($page);
    $this->delete(route('sites.destroy', $site))->assertRedirect(route('dashboard'));
    $this->assertModelMissing($site);
    $this->assertModelMissing($homepage);
    $this->assertModelExists($other);
});

it('saves full drafts and renders only the persisted version in the private preview', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio']);
    $site = $owner->sites()->sole();
    $page = $site->pages()->sole();
    $params = [$site, $page];

    $this->get(route('pages.edit', $params))
        ->assertHeaderMissing('Link')
        ->assertInertia(fn (Assert $view) => $view
            ->component('builder/edit')
            ->has('pages', 1)
            ->where('pages.0.slug', 'home')
            ->where('page.draft_version', 1)
            ->where('document.content.0.type', 'Hero'));

    $document = [
        'root' => ['props' => []],
        'content' => [
            ['type' => 'Text', 'props' => ['id' => 'text-1', 'heading' => 'Our story', 'body' => 'The draft copy.']],
            ['type' => 'CallToAction', 'props' => [
                'id' => 'cta-1', 'heading' => 'Visit us', 'body' => '',
                'linkLabel' => 'Contact', 'linkUrl' => 'https://example.com/contact',
            ]],
        ],
        'zones' => [],
    ];

    $this->putJson(route('pages.draft', $params), ['document' => $document, 'version' => 1])
        ->assertOk()->assertJsonPath('version', 2);

    $this->putJson(route('pages.draft', $params), [
        'document' => ['root' => [], 'content' => []],
        'version' => 1,
    ])->assertConflict();

    $document['content'][1]['props']['linkUrl'] = 'javascript:alert(1)';
    $this->putJson(route('pages.draft', $params), ['document' => $document, 'version' => 2])
        ->assertUnprocessable()->assertJsonValidationErrors('document');

    $this->get(route('pages.preview', $params))
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $view) => $view
            ->component('builder/preview')
            ->where('site.id', $site->id)
            ->where('site.name', 'Studio')
            ->where('document.content.0.props.heading', 'Our story')
            ->where('document.content.1.props.linkUrl', 'https://example.com/contact')
            ->where('document.root.props', []));
});

it('blocks cross-account access and mismatched nested routes', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio']);
    $site = $owner->sites()->sole();
    $page = $site->pages()->sole();

    $visitor = User::factory()->create();
    $visitorSite = $visitor->sites()->create(['name' => 'Visitor site']);

    auth()->logout();
    $this->get(route('pages.preview', [$site, $page]))->assertRedirect(route('login'));

    $this->actingAs($visitor);
    foreach ([
        ['GET', 'sites.show', [$site]],
        ['GET', 'sites.settings', [$site]],
        ['PUT', 'sites.update', [$site]],
        ['DELETE', 'sites.destroy', [$site]],
        ['POST', 'pages.store', [$site]],
        ['GET', 'pages.edit', [$site, $page]],
        ['GET', 'pages.preview', [$site, $page]],
        ['PUT', 'pages.draft', [$site, $page]],
        ['PUT', 'pages.update', [$site, $page]],
        ['DELETE', 'pages.destroy', [$site, $page]],
        ['GET', 'pages.preview', [$visitorSite, $page]],
    ] as [$method, $name, $parameters]) {
        $this->json($method, route($name, $parameters))->assertNotFound();
    }

    $this->assertModelExists($site);
    $this->assertModelExists($page);
});
