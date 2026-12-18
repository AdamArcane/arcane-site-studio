<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['publishing.domain' => 'sites.example.test', 'publishing.renderer.node' => '', 'billing.prices' => []]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();
    $this->dashboard = fn (string $name, mixed $parameters = []) => rtrim((string) config('app.url'), '/')
        .route($name, $parameters, absolute: false);
    $this->archive = fn (bool $archived = true, $site = null) => $this->actingAs($this->owner)
        ->put(($this->dashboard)('sites.archive', $site ?? $this->site), ['archived' => $archived]);
    $this->publish = fn () => $this->actingAs($this->owner)->post(($this->dashboard)('publications.store', $this->site), [
        'subdomain' => 'pottery',
        'homepage' => $this->page->id,
        'source' => SiteSnapshot::fingerprint($this->site->fresh(), $this->site->pages()->oldest('id')->get()),
        'version' => $this->site->fresh()->publication_version,
    ])->assertSessionHasNoErrors();
    $this->sell = fn () => config([
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => 'fake-secret',
        'cashier.webhook.secret' => 'fake-signing-secret',
        'billing.prices' => ['monthly' => 'price_month'],
    ]);
});

it('takes a live website offline and brings the same version back on restore', function () {
    ($this->publish)();
    $this->get('http://pottery.sites.example.test/')->assertOk();

    ($this->archive)()->assertRedirect(($this->dashboard)('dashboard'));
    expect($this->site->fresh()->archived_at)->not->toBeNull();
    $this->get('http://pottery.sites.example.test/')->assertNotFound();

    ($this->archive)(false)->assertSessionHasNoErrors();
    expect($this->site->fresh()->archived_at)->toBeNull();
    $this->get('http://pottery.sites.example.test/')->assertOk();
});

it('lists archived websites apart from active ones', function () {
    ($this->archive)();

    $list = fn (array $query, int $count, bool $archived) => $this->actingAs($this->owner)
        ->get(route('dashboard', $query))->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')->has('sites.data', $count)->where('archived', $archived)->where('archivedCount', 1));

    $list([], 0, false);
    $list(['archived' => 1], 1, true);
});

it('keeps an archived website read-only apart from restoring and deleting it', function () {
    ($this->archive)();

    $this->actingAs($this->owner)->get(($this->dashboard)('sites.show', $this->site))
        ->assertRedirect(route('dashboard', ['archived' => 1]));
    $this->actingAs($this->owner)->get(($this->dashboard)('pages.edit', [$this->site, $this->page]))->assertRedirect();
    $this->actingAs($this->owner)->put(($this->dashboard)('site-seo.update', $this->site), ['faviconId' => null, 'description' => 'x', 'shareImageId' => null, 'hideFromSearch' => false])
        ->assertRedirect();
    expect($this->site->fresh()->seo)->toBeNull();

    $this->actingAs($this->owner)->delete(($this->dashboard)('sites.destroy', $this->site))->assertRedirect();
    expect($this->owner->sites()->count())->toBe(0);
});

it('frees the Free website slot while archived and enforces it on restore', function () {
    ($this->sell)();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Second'])->assertSessionHasErrors('name');

    ($this->archive)();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Second'])->assertSessionHasNoErrors();
    expect($this->owner->sites()->count())->toBe(2);

    ($this->archive)(false);
    expect($this->site->fresh()->archived_at)->not->toBeNull();
});

it('keeps other accounts out', function () {
    $this->actingAs(User::factory()->create())
        ->put(($this->dashboard)('sites.archive', $this->site), ['archived' => true])->assertNotFound();
    expect($this->site->fresh()->archived_at)->toBeNull();

    ($this->archive)();
    $this->actingAs(User::factory()->create())
        ->get(($this->dashboard)('sites.show', $this->site))->assertNotFound();
});
