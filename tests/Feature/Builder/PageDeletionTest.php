<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    config(['publishing.domain' => 'sites.example.test']);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->home = $this->site->pages()->sole();
    $this->about = $this->site->pages()->create([
        'title' => 'About',
        'slug' => 'about',
        'content' => ['root' => [], 'content' => []],
    ]);
    $this->publish = function (): void {
        $this->postJson(route('pages.publish', [$this->site, $this->about]), [
            'version' => 0,
            'draft_version' => 1,
            'subdomain' => 'studio-north',
            'homepage' => $this->home->id,
            'homepage_version' => 1,
        ])->assertOk();
    };
});

it('removes a deleted page from the live website', function () {
    ($this->publish)();
    $previous = $this->site->refresh()->live_publication_id;

    $this->delete(route('pages.destroy', [$this->site, $this->about]))->assertSessionHasNoErrors();

    $this->site->refresh();
    $live = $this->site->publications()->findOrFail($this->site->live_publication_id);
    expect($this->site->live_publication_id)->not->toBe($previous)
        ->and(array_column($live->snapshot['pages'], 'slug'))->toBe(['home'])
        ->and($this->site->publication_version)->toBe(2)
        ->and($this->about->fresh())->toBeNull();
    $this->get('http://studio-north.sites.example.test/about')->assertNotFound();
});

it('keeps the live homepage until the website no longer depends on it', function () {
    ($this->publish)();

    $this->delete(route('pages.destroy', [$this->site, $this->home]))->assertSessionHasErrors('page');
    expect($this->home->fresh())->not->toBeNull()
        ->and($this->site->publications()->count())->toBe(1);

    $this->delete(route('publications.destroy', $this->site), ['version' => 1]);
    $this->delete(route('pages.destroy', [$this->site, $this->home]))->assertSessionHasNoErrors();
    expect($this->home->fresh())->toBeNull();
});

it('tells the pages list which pages are live', function () {
    $this->get(route('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('pages.data.0.live', false));

    ($this->publish)();

    $this->get(route('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('pages.data.0.liveHomepage', true)
        ->where('pages.data.1.live', true)
        ->where('pages.data.1.liveHomepage', false));
});
