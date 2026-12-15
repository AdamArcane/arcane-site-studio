<?php

use App\Models\PageEditProposal;
use App\Models\SiteProposal;
use App\Models\User;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->home = $this->site->pages()->sole();
    $this->theme = [
        'accent' => '#214d42',
        'surface' => '#f8efe0',
        'headingFont' => 'sans',
        'bodyFont' => 'serif',
    ];
});

function uploadSitePhoto(): void
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');
    test()->post(route('site-media.store', test()->site), [
        'image' => UploadedFile::fake()->createWithContent('studio.png', $png),
    ])->assertRedirect(route('site-media.index', test()->site));
}

function imageTextDocument(?string $assetId): array
{
    return ['root' => [], 'content' => [[
        'type' => 'ImageText',
        'props' => [
            'id' => 'studio',
            'heading' => 'Our studio',
            'body' => 'Make something by hand.',
            'assetId' => $assetId,
            'alt' => 'Pottery studio',
        ],
    ]]];
}

it('uses the same saved theme across existing pages, editors and previews', function () {
    $this->get(route('site-theme.edit', $this->site))->assertInertia(fn (Assert $view) => $view
        ->component('sites/theme')->where('theme', SiteDesign::DEFAULT_THEME));
    $this->put(route('site-theme.update', $this->site), $this->theme)
        ->assertRedirect(route('site-theme.edit', $this->site));
    $this->putJson(route('site-theme.update', $this->site), [
        ...$this->theme,
        'accent' => 'red; background: url(example)',
        'bodyFont' => 'custom',
    ])->assertUnprocessable()->assertJsonValidationErrors(['accent', 'bodyFont']);

    $other = $this->site->pages()->create([
        'title' => 'About', 'slug' => 'about', 'content' => ['root' => [], 'content' => []],
    ]);

    foreach (['pages.edit', 'pages.preview'] as $route) {
        foreach ([$this->home, $other] as $page) {
            $this->get(route($route, [$this->site, $page]))->assertInertia(fn (Assert $view) => $view
                ->where('design.theme', $this->theme)->where('design.siteId', $this->site->id));
        }
    }

    expect($this->home->refresh()->draft_version)->toBe(1);
});

it('streams owner images and keeps archived references usable in saved previews', function () {
    uploadSitePhoto();
    $image = $this->site->images()->sole();
    $imageParams = [$this->site, $image];
    $pageParams = [$this->site, $this->home];

    Storage::disk('site-media')->assertExists(SiteImageStorage::path($this->site, $image->id));
    $response = $this->get(route('site-media.show', $imageParams))
        ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
    $this->get(route('pages.edit', $pageParams))->assertInertia(fn (Assert $view) => $view
        ->where('design.images.0.id', $image->id));

    $document = imageTextDocument($image->id);
    $this->putJson(route('pages.draft', $pageParams), ['version' => 1, 'document' => $document])
        ->assertOk()->assertJsonPath('version', 2);
    $this->patch(route('site-media.update', $imageParams), ['archived' => true])->assertRedirect();
    $this->get(route('site-media.index', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('images.data', []));
    $this->get(route('site-media.index', ['site' => $this->site, 'archived' => 1]))
        ->assertInertia(fn (Assert $view) => $view->where('images.data.0.id', $image->id));

    $this->get(route('pages.preview', $pageParams))->assertInertia(fn (Assert $view) => $view
        ->where('document.content.0.props.assetId', $image->id)
        ->where('design.images.0.archived', true)->where('design.images.0.id', $image->id));

    $this->patch(route('site-media.update', $imageParams), ['archived' => false])->assertRedirect();
    expect($image->refresh()->archived_at)->toBeNull();
    $this->delete(route('sites.destroy', $this->site))->assertRedirect(route('dashboard'));
    Storage::disk('site-media')->assertMissing(SiteImageStorage::path($this->site, $image->id));
});

it('returns an immediately usable private image for uploads from the asset picker', function () {
    $upload = route('site-media.store', $this->site);
    $this->postJson($upload, [
        'image' => UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    ])->assertUnprocessable()->assertJsonValidationErrors('image');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQImWNgYGAAAAAEAAGjChXjAAAAAElFTkSuQmCC');
    $response = $this->postJson($upload, [
        'image' => UploadedFile::fake()->createWithContent('new-logo.png', $png),
    ])->assertCreated();

    $image = $this->site->images()->sole();
    $url = route('site-media.show', [$this->site, $image], absolute: false);
    $response->assertExactJson([
        'id' => $image->id,
        'name' => 'new-logo.png',
        'archived' => false,
        'url' => $url,
    ]);
    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');

    $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    $this->postJson($upload, [
        'image' => UploadedFile::fake()->createWithContent('other.png', $png),
    ])->assertNotFound();
    expect($this->site->images()->count())->toBe(1);
});

it('rejects unsupported files and prevents accounts or sibling sites from reaching media and theme routes', function () {
    $this->post(route('site-media.store', $this->site), [
        'image' => UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
    ])->assertSessionHasErrors('image');
    expect($this->site->images()->exists())->toBeFalse();
    uploadSitePhoto();

    $image = $this->site->images()->sole();
    $sibling = $this->owner->sites()->create(['name' => 'Other website']);
    $this->get(route('site-media.show', [$sibling, $image]))->assertNotFound();
    $this->patch(route('site-media.update', [$sibling, $image]), ['archived' => true])->assertNotFound();

    $this->actingAs(User::factory()->create());
    foreach ([
        ['GET', 'site-theme.edit', [$this->site]],
        ['PUT', 'site-theme.update', [$this->site]],
        ['GET', 'site-media.index', [$this->site]],
        ['POST', 'site-media.store', [$this->site]],
        ['GET', 'site-media.show', [$this->site, $image]],
        ['PATCH', 'site-media.update', [$this->site, $image]],
    ] as [$method, $name, $params]) {
        $this->json($method, route($name, $params))->assertNotFound();
    }
    auth()->logout();
    $this->get(route('site-media.show', [$this->site, $image]))->assertRedirect(route('login'));
});

it('checks image ownership for normal saves and both proposal editors', function () {
    uploadSitePhoto();
    $foreignImage = $this->site->images()->sole();
    $otherSite = $this->owner->sites()->create(['name' => 'Other website']);
    $starting = imageTextDocument(null);
    $page = $otherSite->pages()->create(['title' => 'Home', 'slug' => 'home', 'content' => $starting]);
    $pageProposal = $page->editProposals()->create([
        'request_key' => (string) Str::uuid(),
        'instruction' => 'Shorten the headline.',
        'status' => PageEditProposal::READY,
        'source_version' => 1,
        'source_document' => $starting,
        'document' => $starting,
    ]);
    $siteProposal = $otherSite->proposals()->create([
        'idempotency_key' => (string) Str::uuid(),
        'brief' => 'A website for a ceramics studio.',
        'status' => SiteProposal::READY,
        'source_pages' => [],
        'pages' => [['title' => 'Home', 'slug' => 'home', 'document' => $starting]],
    ]);

    foreach ([
        route('pages.draft', [$otherSite, $page]),
        route('page-edits.draft', [$otherSite, $page, $pageProposal]),
        route('proposals.draft', [$otherSite, $siteProposal, 0]),
    ] as $route) {
        $this->putJson($route, ['version' => 1, 'document' => imageTextDocument($foreignImage->id)])
            ->assertUnprocessable()->assertJsonValidationErrors('document');
        $this->putJson($route, ['version' => 1, 'document' => $starting])->assertOk();
    }
});

it('removes the deleted account’s media without touching another owner’s files', function () {
    uploadSitePhoto();
    $image = $this->site->images()->sole();
    $ownPath = SiteImageStorage::path($this->site, $image->id);

    $other = User::factory()->create();
    $otherSite = $other->sites()->create(['name' => 'Another site']);
    $otherImage = $otherSite->images()->create(['name' => 'other.png', 'mime_type' => 'image/png']);
    $otherPath = SiteImageStorage::path($otherSite, $otherImage->id);
    Storage::disk('site-media')->put($otherPath, 'other bytes');

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
    Storage::disk('site-media')->assertMissing($ownPath);
    Storage::disk('site-media')->assertExists($otherPath);
    $this->assertDatabaseMissing('site_images', ['id' => $image->id]);
});

it('accepts the bundled fonts and corner styles and loads only the fonts a theme uses', function () {
    $theme = [...$this->theme, 'headingFont' => 'fraunces', 'bodyFont' => 'dm-sans', 'radius' => 'round'];

    $this->put(route('site-theme.update', $this->site), $theme)
        ->assertRedirect(route('site-theme.edit', $this->site));
    expect($this->site->refresh()->theme)->toEqual($theme);

    $this->putJson(route('site-theme.update', $this->site), [...$theme, 'radius' => 'blob'])
        ->assertUnprocessable()->assertJsonValidationErrors('radius');

    expect(SiteDesign::fontAliases($theme))->toBe(['fraunces', 'dm-sans'])
        ->and(SiteDesign::fontAliases(SiteDesign::DEFAULT_THEME))->toBe(['inter'])
        ->and(SiteDesign::fontAliases(['headingFont' => 'serif', 'bodyFont' => 'sans']))->toBe([])
        ->and(SiteDesign::fontAliases(['headingFont' => 'inter', 'bodyFont' => 'inter']))->toBe(['inter'])
        ->and(SiteDesign::fontAliases(['headingFont' => 'nope', 'bodyFont' => 'sans']))->toBe([]);
});

it('saves the section background rhythm and rejects unknown values', function () {
    $theme = [...$this->theme, 'rhythm' => 'alternate'];

    $this->put(route('site-theme.update', $this->site), $theme)
        ->assertRedirect(route('site-theme.edit', $this->site));
    expect($this->site->refresh()->theme)->toEqual($theme);

    $this->putJson(route('site-theme.update', $this->site), [...$theme, 'rhythm' => 'zebra'])
        ->assertUnprocessable()->assertJsonValidationErrors('rhythm');
});
