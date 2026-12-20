<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\SiteImageStore;
use App\SiteDesign\SiteImageUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['publishing.domain' => 'sites.example.test', 'publishing.renderer.node' => '', 'billing.prices' => []]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();
    $png = (function () {
        $image = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    })();
    $this->dashboard = fn (string $name, mixed $parameters) => rtrim((string) config('app.url'), '/')
        .route($name, $parameters, absolute: false);
    $this->image = fn (string $name) => SiteImageStore::add($this->site, $name, 'image/png', $png);
    $this->save = fn (array $input) => $this->actingAs($this->owner)
        ->put(($this->dashboard)('site-seo.update', $this->site), $input + ['faviconId' => null, 'description' => null, 'shareImageId' => null, 'hideFromSearch' => false]);
    $this->publish = fn () => $this->actingAs($this->owner)->post(($this->dashboard)('publications.store', $this->site), [
        'subdomain' => 'pottery',
        'homepage' => $this->page->id,
        'source' => SiteSnapshot::fingerprint($this->site->fresh(), $this->site->pages()->oldest('id')->get()),
        'version' => $this->site->fresh()->publication_version,
    ])->assertSessionHasNoErrors();
});

it('saves the favicon, description and share image', function () {
    $icon = ($this->image)('icon.png');
    $share = ($this->image)('share.png');

    ($this->save)(['faviconId' => $icon->id, 'description' => '  Handmade pots.  ', 'shareImageId' => $share->id, 'hideFromSearch' => true])
        ->assertRedirect(route('site-seo.edit', $this->site));

    expect($this->site->fresh()->seo)->toBe(['faviconId' => $icon->id, 'description' => 'Handmade pots.', 'shareImageId' => $share->id, 'hideFromSearch' => true]);
    $this->actingAs($this->owner->fresh())->get(route('site-seo.edit', $this->site))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('sites/seo')->where('seo.description', 'Handmade pots.'));
});

it('rejects images from another website and long descriptions', function () {
    $other = User::factory()->create();
    $this->actingAs($other)->post(route('sites.store'), ['name' => 'Other']);
    $foreign = SiteImageStore::add($other->sites()->sole(), 'x.png', 'image/png', 'x');

    ($this->save)(['faviconId' => $foreign->id])->assertSessionHasErrors('faviconId');
    ($this->save)(['shareImageId' => $foreign->id])->assertSessionHasErrors('shareImageId');
    ($this->save)(['description' => str_repeat('a', 301)])->assertSessionHasErrors('description');
    expect($this->site->fresh()->seo)->toBeNull();
});

it('keeps other accounts out', function () {
    $this->actingAs(User::factory()->create())
        ->get(($this->dashboard)('site-seo.edit', $this->site))->assertNotFound();
    $this->actingAs(User::factory()->create())
        ->put(($this->dashboard)('site-seo.update', $this->site), ['faviconId' => null, 'description' => 'x', 'shareImageId' => null])
        ->assertNotFound();
});

it('publishes the tags with settings and keeps drafts private', function () {
    $icon = ($this->image)('icon.png');
    $share = ($this->image)('share.png');
    ($this->save)(['faviconId' => $icon->id, 'description' => 'Handmade pots.', 'shareImageId' => $share->id]);

    $live = fn () => $this->get('http://pottery.sites.example.test/')->assertOk();
    ($this->publish)();

    $live()->assertSee('<link rel="icon" href="/_media/'.$icon->id.'" type="image/png">', false)
        ->assertSee('<meta name="description" content="Handmade pots.">', false)
        ->assertSee('<meta property="og:image" content="http://pottery.sites.example.test/_media/'.$share->id.'">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
    $this->get('http://pottery.sites.example.test/_media/'.$share->id)->assertOk();

    ($this->save)(['description' => 'Changed draft.']);
    $live()->assertSee('Handmade pots.')->assertDontSee('Changed draft.');
    expect(SiteSnapshot::changes($this->site->fresh(), $this->site->publications()->latest('id')->first()->snapshot, $this->site->pages, $this->page->id))
        ->toContain('Search and sharing');
});

it('lets a page description override the default and falls back without images', function () {
    $this->page->update(['seo_description' => 'About this page.']);
    ($this->save)(['description' => 'Site default.']);
    ($this->publish)();

    $this->get('http://pottery.sites.example.test/')->assertOk()
        ->assertSee('<meta name="description" content="About this page.">', false)
        ->assertDontSee('rel="icon"', false)
        ->assertDontSee('og:image', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false);

    $this->page->update(['seo_description' => null]);
    ($this->actingAs($this->owner)->post(($this->dashboard)('publications.settings', $this->site), [
        'source' => SiteSnapshot::settingsFingerprint($this->site->fresh()),
        'version' => $this->site->fresh()->publication_version,
    ]));
});

it('says where a chosen image is used', function () {
    $icon = ($this->image)('icon.png');
    ($this->save)(['faviconId' => $icon->id]);

    expect(SiteImageUsage::of($this->site->fresh(), $icon->id))->toContain('the favicon');
});

it('asks search engines to skip a hidden website once published', function () {
    ($this->save)(['hideFromSearch' => true])->assertSessionHasNoErrors();
    expect($this->site->fresh()->seo['hideFromSearch'])->toBeTrue();
    $this->get('http://pottery.sites.example.test/')->assertNotFound();

    ($this->publish)();
    $this->get('http://pottery.sites.example.test/')->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    ($this->save)(['hideFromSearch' => false]);
    $this->get('http://pottery.sites.example.test/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('does not ask for noindex by default', function () {
    ($this->publish)();
    $this->get('http://pottery.sites.example.test/')->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')->assertDontSee('name="robots"', false);
});

it('serves a sitemap of the published pages and points robots.txt at it', function () {
    $this->site->pages()->create([
        'title' => 'About', 'slug' => 'about',
        'content' => ['root' => [], 'content' => []],
    ]);
    $this->site->pages()->create([
        'title' => 'Private notes', 'slug' => 'notes',
        'content' => ['root' => [], 'content' => []],
    ])->delete();
    ($this->publish)();

    $this->get('http://pottery.sites.example.test/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie')
        ->assertSee('<loc>http://pottery.sites.example.test/</loc>', false)
        ->assertSee('<loc>http://pottery.sites.example.test/about</loc>', false)
        ->assertDontSee('notes');

    $this->get('http://pottery.sites.example.test/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee("User-agent: *\nAllow: /\n\nSitemap: http://pottery.sites.example.test/sitemap.xml", false);
});

it('lists only what was published, not later draft changes', function () {
    ($this->publish)();
    $this->site->pages()->create([
        'title' => 'Later', 'slug' => 'later',
        'content' => ['root' => [], 'content' => []],
    ]);

    $this->get('http://pottery.sites.example.test/sitemap.xml')->assertOk()->assertDontSee('later');
});

it('keeps crawlers out of a hidden website and gives it no sitemap', function () {
    ($this->save)(['hideFromSearch' => true]);
    ($this->publish)();

    $this->get('http://pottery.sites.example.test/robots.txt')->assertOk()
        ->assertSee("User-agent: *\nDisallow: /", false)->assertDontSee('Sitemap');
    $this->get('http://pottery.sites.example.test/sitemap.xml')->assertNotFound();
});

it('has no robots.txt or sitemap before publishing or after unpublishing', function () {
    foreach (['robots.txt', 'sitemap.xml'] as $file) {
        $this->get("http://pottery.sites.example.test/{$file}")->assertNotFound();
    }

    ($this->publish)();
    $this->actingAs($this->owner)->delete(($this->dashboard)('publications.destroy', $this->site), ['version' => $this->site->fresh()->publication_version])
        ->assertSessionHasNoErrors();

    foreach (['robots.txt', 'sitemap.xml'] as $file) {
        $this->get("http://pottery.sites.example.test/{$file}")->assertNotFound();
    }
});

it('does not serve the files from the dashboard host', function () {
    ($this->publish)();

    $this->get(($this->dashboard)('home', []).'robots.txt')->assertNotFound();
    $this->get('http://studio.sites.example.test/sitemap.xml')->assertNotFound();
});
