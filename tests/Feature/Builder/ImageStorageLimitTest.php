<?php

use App\Models\User;
use App\SiteDesign\SiteImageQuota;
use App\SiteDesign\SiteImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    config([
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => 'fake-secret',
        'cashier.webhook.secret' => 'fake-signing-secret',
        'billing.prices' => ['monthly' => 'price_month'],
        'billing.storage.free' => 1,
        'billing.storage.plus' => 2,
    ]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
});

it('records the size of each stored image', function () {
    $image = SiteImageStore::add($this->site, 'a.png', 'image/png', str_repeat('a', 1000));

    expect($image->bytes)->toBe(1000)->and(SiteImageQuota::used($this->site))->toBe(1000);
});

it('refuses an image that would go past the allowance and stores nothing', function () {
    SiteImageStore::add($this->site, 'a.png', 'image/png', str_repeat('a', 1024 * 1024 - 10));

    expect(fn () => SiteImageStore::add($this->site, 'b.png', 'image/png', str_repeat('b', 11)))
        ->toThrow(ValidationException::class);
    expect($this->site->images()->count())->toBe(1);
    expect(Storage::disk('site-media')->allFiles())->toHaveCount(1);
});

it('frees space when an image is deleted', function () {
    $image = SiteImageStore::add($this->site, 'a.png', 'image/png', str_repeat('a', 1024 * 1024));

    $this->delete(route('site-media.destroy', [$this->site, $image]))->assertRedirect();

    expect(SiteImageQuota::used($this->site))->toBe(0);
    SiteImageStore::add($this->site, 'b.png', 'image/png', str_repeat('b', 1024));
});

it('reports the allowance on the media page and rejects uploads when full', function () {
    SiteImageStore::add($this->site, 'a.png', 'image/png', str_repeat('a', 1024 * 1024));

    $this->get(route('site-media.index', $this->site))->assertInertia(
        fn ($page) => $page->where('storage.used', 1024 * 1024)->where('storage.limit', 1024 * 1024),
    );

    $this->post(route('site-media.store', $this->site), ['image' => UploadedFile::fake()->image('c.png', 40, 40)])
        ->assertSessionHasErrors('image');
});

it('gives Plus websites the larger allowance and zero means unlimited', function () {
    expect(SiteImageQuota::limit($this->site))->toBe(1024 * 1024);

    // Where Plus is not for sale, every website gets the Plus value.
    config(['billing.prices' => []]);
    expect(SiteImageQuota::limit($this->site))->toBe(2 * 1024 * 1024);

    config(['billing.storage.plus' => 0]);
    expect(SiteImageQuota::limit($this->site))->toBeNull();
});

it('keeps another account out of the media page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('site-media.index', $this->site))->assertNotFound();
});
