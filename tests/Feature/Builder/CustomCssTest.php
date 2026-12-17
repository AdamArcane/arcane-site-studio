<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'publishing.domain' => 'sites.example.test',
        'publishing.renderer.node' => '',
        'billing.prices' => [],
    ]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();

    // Saving after a visit to the customer host must still reach the dashboard.
    $this->dashboard = fn (string $name, mixed $parameters) => rtrim((string) config('app.url'), '/')
        .route($name, $parameters, absolute: false);
    $this->sell = fn () => config([
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => 'fake-secret',
        'cashier.webhook.secret' => 'fake-signing-secret',
        'billing.prices' => ['monthly' => 'price_month'],
    ]);
    $this->save = fn (string $css) => $this->actingAs($this->owner)
        ->put(($this->dashboard)('site-css.update', $this->site), ['css' => $css]);
    $this->publish = fn () => $this->actingAs($this->owner)->post(($this->dashboard)('publications.store', $this->site), [
        'subdomain' => 'pottery',
        'homepage' => $this->page->id,
        'source' => SiteSnapshot::fingerprint($this->site->fresh(), $this->site->pages()->oldest('id')->get()),
        'version' => $this->site->fresh()->publication_version,
    ])->assertSessionHasNoErrors();
    $this->live = fn () => $this->get('http://pottery.sites.example.test/')->assertOk();
});

it('keeps saved CSS private until the website settings are published', function () {
    ($this->save)('h1 { color: red }')->assertRedirect(route('site-css.edit', $this->site));
    ($this->publish)();
    ($this->live)()->assertSee('<style id="custom-css">h1 { color: red }</style>', false);

    ($this->save)('h1 { color: blue }')->assertSessionHasNoErrors();
    ($this->live)()->assertSee('color: red', false)->assertDontSee('color: blue', false);

    $this->actingAs($this->owner)->post(($this->dashboard)('publications.settings', $this->site), [
        'source' => SiteSnapshot::settingsFingerprint($this->site->fresh()),
        'version' => $this->site->fresh()->publication_version,
    ])->assertSessionHasNoErrors();
    ($this->live)()->assertSee('color: blue', false);
});

it('cannot be used to close the style element', function () {
    ($this->save)('a::after { content: "</style><script>alert(1)</script>" }');
    ($this->publish)();

    ($this->live)()->assertDontSee('</style><script>alert(1)', false)->assertSee('<\/style>', false);
});

it('serves and accepts CSS only with Plus when Plus is for sale', function () {
    ($this->save)('h1 { color: red }');
    ($this->publish)();
    ($this->sell)();

    ($this->live)()->assertDontSee('color: red', false);
    ($this->save)('h1 { color: blue }')->assertForbidden();
    expect($this->site->fresh()->custom_css)->toBe('h1 { color: red }');

    $this->site->forceFill(['custom_domains_enabled' => true])->save();
    ($this->live)()->assertSee('color: red', false);
});

it('previews the saved CSS on a draft page without publishing it', function () {
    ($this->save)('h1 { color: red }');

    $this->actingAs($this->owner)->get(route('site-css.preview', [$this->site, $this->page]))
        ->assertOk()->assertViewIs('published')->assertSee('color: red', false);
    expect($this->site->fresh()->live_publication_id)->toBeNull();
});

it('rejects CSS that is too long', function () {
    ($this->save)(str_repeat('a', 20001))->assertSessionHasErrors('css');
});

it('keeps another account away from a website’s CSS', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('site-css.edit', $this->site))->assertNotFound();
    $this->put(($this->dashboard)('site-css.update', $this->site), ['css' => 'h1 {}'])->assertNotFound();
    $this->get(route('site-css.preview', [$this->site, $this->page]))->assertNotFound();
});

it('does not preview another website’s page', function () {
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Second']);
    $other = $this->owner->sites()->whereKeyNot($this->site->id)->sole();

    $this->get(route('site-css.preview', [$this->site, $other->pages()->sole()]))->assertNotFound();
});

it('stores class names on blocks and rejects other characters', function () {
    $save = fn (string $classes) => $this->actingAs($this->owner)->putJson(route('pages.draft', [$this->site, $this->page]), [
        'version' => $this->page->fresh()->draft_version,
        'document' => ['root' => [], 'content' => [[
            'type' => 'Hero',
            'props' => ['id' => 'hero', 'heading' => 'Hi', 'body' => null, 'presentation' => ['classes' => $classes]],
        ]]],
    ]);

    $save('highlight Big-2')->assertOk();
    $save('a"><script>')->assertUnprocessable();
    expect($this->page->fresh()->content['content'][0]['props']['presentation']['classes'])->toBe('highlight Big-2');
});

it('tells the editor whether to offer class names', function () {
    $design = fn (bool $expected) => $this->actingAs($this->owner->fresh())->get(route('pages.edit', [$this->site, $this->page]))
        ->assertInertia(fn (Assert $page) => $page->where('design.customCss', $expected));

    $design(true);
    ($this->sell)();
    $design(false);
});
