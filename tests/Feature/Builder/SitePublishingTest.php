<?php

use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->home = $this->site->pages()->sole();
    $this->publicRoot = 'http://studio-north.sites.example.test';
});

function publishingDashboardUrl(string $name, Site|array $parameters): string
{
    return rtrim((string) config('app.url'), '/').route($name, $parameters, absolute: false);
}

function publicationInput(Site $site, Page $homepage, string $label = 'studio-north'): array
{
    $site->refresh();

    return [
        'subdomain' => $label,
        'homepage' => $homepage->id,
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => $site->publication_version,
    ];
}

function addPublishedPage(Site $site, string $title, string $slug): Page
{
    return $site->pages()->create([
        'title' => $title,
        'slug' => $slug,
        'content' => ['root' => [], 'content' => [[
            'type' => 'Text',
            'props' => ['id' => $slug, 'heading' => $title, 'body' => null],
        ]]],
    ]);
}

it('reserves the dashboard and infrastructure hostnames on the publishing domain', function () {
    $endpoint = publishingDashboardUrl('publications.store', $this->site);
    $this->post($endpoint, publicationInput($this->site, $this->home, 'studio'))->assertSessionHasErrors('subdomain');
    $this->post($endpoint, publicationInput($this->site, $this->home, 'www'))->assertSessionHasErrors('subdomain');
    expect($this->site->publications()->exists())->toBeFalse();

    auth()->logout();
    $this->get('http://studio.sites.example.test/login')->assertOk();
    $this->get('http://www.sites.example.test/login')->assertNotFound();
});

it('publishes an approved theme and homepage and leaves all later draft edits private', function () {
    $about = addPublishedPage($this->site, 'Our studio', 'about');
    $form = publishingDashboardUrl('publications.index', $this->site);
    $publish = publishingDashboardUrl('publications.store', $this->site);
    $this->get($form)->assertInertia(fn (Assert $view) => $view
        ->component('sites/publishing')
        ->where('domain', 'sites.example.test')
        ->where('site.live_publication_id', null)
        ->where('sitePublication', ['published' => false, 'suspended' => false, 'url' => null, 'upgrade' => false])
        ->where('pages.1.id', $about->id));

    $this->site->theme = ['accent' => '#214d42', 'surface' => '#f8efe0', 'headingFont' => 'sans', 'bodyFont' => 'serif'];
    $this->site->save();
    $this->post($publish, publicationInput($this->site, $about))->assertRedirect($form);
    $this->get(publishingDashboardUrl('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('sitePublication', ['published' => true, 'suspended' => false, 'url' => $this->publicRoot.'/', 'upgrade' => false]));

    $this->putJson(publishingDashboardUrl('pages.draft', [$this->site, $about]), [
        'version' => 1,
        'document' => ['root' => [], 'content' => [[
            'type' => 'Text',
            'props' => ['id' => 'about', 'heading' => 'Unpublished changes', 'body' => null],
        ]]],
    ])->assertOk();
    $this->put(publishingDashboardUrl('pages.update', [$this->site, $about]), ['title' => 'Renamed draft', 'slug' => 'renamed'])->assertRedirect();
    addPublishedPage($this->site, 'Private page', 'private-page');
    $this->site->theme = null;
    $this->site->name = 'Private website name';
    $this->site->save();

    auth()->logout();
    $response = $this->get($this->publicRoot.'/')
        ->assertOk()->assertViewIs('published')->assertHeaderMissing('Set-Cookie');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $payload = $response->viewData('payload');
    expect($payload['name'])->toBe('Studio North')
        ->and($payload['document']['content'][0]['props']['heading'])->toBe('Our studio')
        ->and($payload['navigation'][1])->toBe(['title' => 'Our studio', 'url' => '/', 'current' => true, 'header' => true, 'footer' => false])
        ->and($payload['design']['theme']['accent'])->toBe('#214d42')
        ->and($payload)->not->toHaveKey('auth');

    $this->get($this->publicRoot.'/home')->assertOk();
    $this->get($this->publicRoot.'/renamed')->assertNotFound();
    $this->get($this->publicRoot.'/private-page')->assertNotFound();
    $this->get('http://unknown.sites.example.test/')->assertNotFound();
});

it('restores earlier snapshots without modifying drafts and takes public pages and assets offline', function () {
    $image = $this->site->images()->create(['name' => 'studio.png', 'mime_type' => 'image/png']);
    $private = $this->site->images()->create(['name' => 'private.png', 'mime_type' => 'image/png']);
    Storage::disk('site-media')->put(SiteImageStorage::path($this->site, $image->id), 'published bytes');
    Storage::disk('site-media')->put(SiteImageStorage::path($this->site, $private->id), 'private bytes');

    $homeDocument = ['root' => [], 'content' => [[
        'type' => 'ImageText',
        'props' => [
            'id' => 'studio-image', 'heading' => 'Our original studio', 'body' => null,
            'assetId' => $image->id, 'alt' => 'Studio',
        ],
    ]]];
    $this->home->update(['content' => $homeDocument]);
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))->assertRedirect();
    $original = $this->site->publications()->sole();

    $imgUrl = $this->publicRoot.'/_media/'.$image->id;
    $this->get($imgUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent('published bytes');
    $this->get($this->publicRoot.'/_media/'.$private->id)->assertNotFound();

    $newHome = addPublishedPage($this->site, 'A second homepage', 'new-home');
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $newHome))->assertRedirect();
    $this->delete(publishingDashboardUrl('pages.destroy', [$this->site, $this->home]))->assertRedirect();
    $this->get($this->publicRoot.'/')->assertSee('A second homepage');
    $this->get($imgUrl)->assertNotFound();

    $this->post(publishingDashboardUrl('publications.restore', [$this->site, $original]), ['version' => 2])
        ->assertSessionHasErrors('version');
    $this->post(publishingDashboardUrl('publications.restore', [$this->site, $original]), ['version' => 3])
        ->assertRedirect(publishingDashboardUrl('publications.index', $this->site));
    $this->get($this->publicRoot.'/')->assertSee('Our original studio');
    $this->get($imgUrl)->assertOk();
    expect($this->site->pages()->sole()->id)->toBe($newHome->id)
        ->and($this->site->publications()->count())->toBe(3);

    $this->delete(publishingDashboardUrl('publications.destroy', $this->site), ['version' => 4])->assertRedirect();
    $this->get($this->publicRoot.'/')->assertNotFound();
    $this->get($imgUrl)->assertNotFound();
    $this->get(publishingDashboardUrl('site-theme.edit', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('sitePublication', ['published' => false, 'suspended' => false, 'url' => null, 'upgrade' => false]));
    expect($this->site->refresh()->public_subdomain)->toBe('studio-north')
        ->and($this->site->live_publication_id)->toBeNull();
});

it('rejects stale reviews, invalid homepages and conflicting subdomains', function () {
    $stale = publicationInput($this->site, $this->home);
    $this->put(publishingDashboardUrl('pages.update', [$this->site, $this->home]), ['title' => 'Review this first', 'slug' => 'home'])
        ->assertRedirect();

    $endpoint = publishingDashboardUrl('publications.store', $this->site);
    $this->post($endpoint, $stale)->assertSessionHasErrors('source');
    $this->post($endpoint, [...publicationInput($this->site, $this->home), 'homepage' => 999])
        ->assertSessionHasErrors('homepage');
    $this->post($endpoint, [...publicationInput($this->site, $this->home), 'subdomain' => 'foo.bar'])
        ->assertSessionHasErrors('subdomain');
    expect($this->site->publications()->exists())->toBeFalse();
    $this->post($endpoint, publicationInput($this->site, $this->home))->assertRedirect();

    $other = $this->owner->sites()->create(['name' => 'Another studio']);
    $otherHome = addPublishedPage($other, 'Workshop', 'workshop');
    $this->post(publishingDashboardUrl('publications.store', $other), publicationInput($other, $otherHome))
        ->assertSessionHasErrors('subdomain');
    expect($other->refresh()->live_publication_id)->toBeNull()->and($other->publications()->exists())->toBeFalse();
});

it('protects publishing actions and prevents dashboard routes from running on customer hosts', function () {
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))->assertRedirect();
    $publication = $this->site->publications()->sole();
    $sibling = $this->owner->sites()->create(['name' => 'Sibling']);
    $this->post(publishingDashboardUrl('publications.restore', [$sibling, $publication]), ['version' => 0])->assertNotFound();

    foreach (['/login', '/dashboard', '/up', "/sites/{$this->site->id}/publishing"] as $path) {
        $this->get($this->publicRoot.$path)->assertNotFound();
    }
    $this->get('http://sites.example.test/login')->assertNotFound();
    $this->get('http://nested.studio-north.sites.example.test/login')->assertNotFound();
    $this->post($this->publicRoot."/sites/{$this->site->id}/publishing")->assertNotFound();

    $this->actingAs(User::factory()->create());
    foreach ([
        ['GET', 'sites.show', [$this->site]],
        ['GET', 'publications.index', [$this->site]],
        ['POST', 'publications.store', [$this->site]],
        ['DELETE', 'publications.destroy', [$this->site]],
        ['POST', 'publications.restore', [$this->site, $publication]],
    ] as [$method, $route, $params]) {
        $this->json($method, publishingDashboardUrl($route, $params))->assertNotFound();
    }
});

it('fails closed when hosting is unavailable and when a referenced image is missing', function () {
    $image = $this->site->images()->create(['name' => 'missing.png', 'mime_type' => 'image/png']);
    $this->home->update(['content' => ['root' => [], 'content' => [[
        'type' => 'ImageText',
        'props' => ['id' => 'hero', 'heading' => 'Studio', 'body' => null, 'assetId' => $image->id, 'alt' => null],
    ]]]]);
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))
        ->assertSessionHasErrors('source');

    config(['publishing.domain' => parse_url(config('app.url'), PHP_URL_HOST)]);
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))
        ->assertSessionHasErrors('publication');
    expect($this->site->publications()->exists())->toBeFalse();
});

it('publishes and rolls back search metadata while keeping later edits private', function () {
    $settings = publishingDashboardUrl('pages.update', [$this->site, $this->home]);
    $publish = publishingDashboardUrl('publications.store', $this->site);
    $fields = ['title' => 'Home', 'slug' => 'home'];
    $stale = publicationInput($this->site, $this->home);
    $this->put($settings, [...$fields, 'seo_title' => 'Ceramics & Workshops', 'seo_description' => 'Learn with "Studio North".'])
        ->assertRedirect();
    $this->putJson($settings, [...$fields, 'seo_title' => str_repeat('x', 121)])
        ->assertUnprocessable()->assertJsonValidationErrors('seo_title');

    $this->post($publish, $stale)->assertSessionHasErrors('source');
    $this->post($publish, publicationInput($this->site, $this->home))->assertRedirect();
    $previous = $this->site->publications()->sole();
    $this->get($this->publicRoot.'/home')->assertOk()
        ->assertSee('<title>Ceramics &amp; Workshops</title>', false)
        ->assertSee('name="description" content="Learn with &quot;Studio North&quot;."', false)
        ->assertSee('href="'.PublishingHost::url('studio-north').'"', false);

    $this->put($settings, [...$fields, 'seo_title' => '', 'seo_description' => ''])->assertRedirect();
    $this->get($this->publicRoot.'/')->assertSee('Ceramics &amp; Workshops', false);
    $this->post($publish, publicationInput($this->site, $this->home))->assertRedirect();
    $this->get($this->publicRoot.'/')->assertSee('<title>Home · Studio North</title>', false)->assertDontSee('name="description"', false);
    $this->post(publishingDashboardUrl('publications.restore', [$this->site, $previous]), ['version' => 2])->assertRedirect();
    $this->get($this->publicRoot.'/')->assertSee('Ceramics &amp; Workshops', false);

    $this->actingAs(User::factory()->create());
    $this->putJson($settings, [...$fields, 'seo_title' => 'Other account'])->assertNotFound();
});

it('publishes only the current page and an explicitly chosen homepage during setup', function () {
    $about = addPublishedPage($this->site, 'About draft', 'about');
    addPublishedPage($this->site, 'Private services', 'services');
    $publish = publishingDashboardUrl('pages.publish', [$this->site, $about]);
    $input = [
        'version' => 0,
        'draft_version' => 1,
        'homepage' => $this->home->id,
        'homepage_version' => 1,
        'subdomain' => 'studio-north',
    ];

    $stranger = User::factory()->create();
    $elsewhere = $stranger->sites()->create(['name' => 'Other']);
    $foreign = addPublishedPage($elsewhere, 'Foreign', 'foreign');
    $this->postJson(publishingDashboardUrl('pages.publish', [$this->site, $foreign]), $input)->assertNotFound();
    $this->postJson($publish, ['homepage' => $foreign->id] + $input)->assertUnprocessable()->assertJsonValidationErrors('homepage');
    $this->postJson($publish, ['homepage_version' => 2] + $input)->assertUnprocessable()->assertJsonValidationErrors('homepage');
    $this->actingAs($stranger)->postJson($publish, $input)->assertNotFound();

    $this->actingAs($this->owner)->postJson($publish, $input)->assertOk()
        ->assertJsonPath('url', $this->publicRoot.'/about')
        ->assertJsonPath('version', 1);
    $this->get(publishingDashboardUrl('pages.edit', [$this->site, $about]))->assertInertia(fn (Assert $view) => $view
        ->where('publication.requiresSetup', false)
        ->where('publication.publishedVersion', 1)
        ->where('publication.url', $this->publicRoot.'/about'));
    $this->get($this->publicRoot.'/')->assertOk();
    $this->get($this->publicRoot.'/about')->assertOk();
    $this->get($this->publicRoot.'/services')->assertNotFound();
});

it('publishes a saved page from the Pages list and returns to that list', function () {
    $list = publishingDashboardUrl('sites.show', $this->site).'?page=1';
    $publish = publishingDashboardUrl('pages.publish', [$this->site, $this->home]);
    $input = [
        'version' => 0,
        'draft_version' => 1,
        'homepage' => $this->home->id,
        'homepage_version' => 1,
        'subdomain' => 'studio-north',
    ];

    $this->get($list)->assertInertia(fn (Assert $view) => $view
        ->where('publication.requiresSetup', true)
        ->where('publication.pages.0.id', $this->home->id)
        ->where('pages.data.0.draft_version', 1));

    $this->from($list)->withHeader('X-Inertia', 'true')
        ->post($publish, ['draft_version' => 2] + $input)
        ->assertRedirect($list)
        ->assertSessionHasErrors('draft_version');

    $this->from($list)->withHeader('X-Inertia', 'true')
        ->post($publish, $input)
        ->assertRedirect($list);

    $this->flushHeaders()->get($list)->assertInertia(fn (Assert $view) => $view
        ->where('publication.requiresSetup', false)
        ->where('publication.version', 1)
        ->where('pages.data.0.liveHomepage', true));
    $this->get($this->publicRoot.'/')->assertOk();
});

it('saves a private homepage choice and makes it live when the page is published', function () {
    $about = addPublishedPage($this->site, 'New homepage', 'about');
    $private = addPublishedPage($this->site, 'Private page', 'private');
    $this->post(publishingDashboardUrl('pages.publish', [$this->site, $this->home]), [
        'version' => 0, 'draft_version' => 1, 'homepage' => $this->home->id,
        'homepage_version' => 1, 'subdomain' => 'studio-north',
    ])->assertRedirect();
    $url = publishingDashboardUrl('pages.publish', [$this->site, $about]);
    $input = ['version' => 1, 'draft_version' => 1, 'make_homepage' => true];
    $this->actingAs(User::factory()->create())->postJson($url, $input)->assertNotFound();
    $choose = publishingDashboardUrl('pages.homepage', [$this->site, $about]);
    $this->put($choose)->assertNotFound();
    $this->actingAs($this->owner);
    $this->put($choose)->assertRedirect();
    expect($this->site->refresh()->homepage_page_id)->toBe($about->id)
        ->and($this->site->publication_version)->toBe(1);
    $this->get($this->publicRoot.'/')->assertSee('Studio North')->assertDontSee('New homepage');
    $this->get($this->publicRoot.'/about')->assertNotFound();
    $this->get(publishingDashboardUrl('publications.index', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('homepageId', $about->id));
    $this->postJson($url, ['version' => 0] + $input)->assertUnprocessable();
    $this->postJson($url, ['draft_version' => 2] + $input)->assertUnprocessable();
    $this->postJson($url, $input)->assertOk()->assertJsonPath('url', $this->publicRoot.'/');
    $this->get($this->publicRoot.'/')->assertSee('New homepage');
    $this->get($this->publicRoot.'/home')->assertOk();
    $this->get($this->publicRoot.'/'.$private->slug)->assertNotFound();
    $this->get(publishingDashboardUrl('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('pages.data.0.liveHomepage', false)->where('pages.data.1.liveHomepage', true));
});

it('keeps other drafts and shared settings private while publishing a page', function () {
    $about = addPublishedPage($this->site, 'Live about', 'about');
    $other = addPublishedPage($this->site, 'Live services', 'services');
    $publicImages = [];
    foreach ([$about, $other] as $imagePage) {
        $image = $this->site->images()->create(['name' => $imagePage->slug.'.png', 'mime_type' => 'image/png']);
        Storage::disk('site-media')->put(SiteImageStorage::path($this->site, $image->id), $imagePage->slug);
        $imagePage->update(['content' => ['root' => [], 'content' => [[
            'type' => 'ImageText',
            'props' => ['id' => $imagePage->slug, 'heading' => $imagePage->title, 'body' => null, 'assetId' => $image->id, 'alt' => null],
        ]]]]);
        $publicImages[$imagePage->slug] = $this->publicRoot.'/_media/'.$image->id;
    }
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))->assertRedirect();
    $first = $this->site->publications()->sole();
    $legacy = $first->snapshot;
    unset($legacy['pages'][2]['id'], $legacy['pages'][2]['draft_version']);
    $first->update(['snapshot' => $legacy]);
    $this->site->update(['name' => 'Draft website name']);
    $other->update(['slug' => 'draft-services', 'title' => 'Private services']);
    $about->update(['slug' => 'services']);
    $publish = publishingDashboardUrl('pages.publish', [$this->site, $about]);
    $this->postJson($publish, ['version' => 1, 'draft_version' => 1])
        ->assertUnprocessable()->assertJsonValidationErrors('publication');
    $about->update(['slug' => 'studio', 'title' => 'About the studio']);
    $draft = ['root' => [], 'content' => [[
        'type' => 'Text',
        'props' => ['id' => 'studio', 'heading' => 'New studio draft', 'body' => null],
    ]]];
    $save = publishingDashboardUrl('pages.draft', [$this->site, $about]);
    $input = ['version' => 1, 'document' => $draft, 'autosave' => true];
    $this->putJson($save, $input)->assertOk()->assertJsonPath('version', 2);
    $this->putJson($save, $input)->assertOk()->assertJsonPath('version', 2);
    expect($about->revisions()->count())->toBe(1);
    $this->get($this->publicRoot.'/about')->assertSee('Live about');
    $this->get($publicImages['about'])->assertOk();
    $this->get($this->publicRoot.'/studio')->assertNotFound();

    $this->postJson($publish, ['version' => 1, 'draft_version' => 1])->assertUnprocessable()->assertJsonValidationErrors('draft_version');
    $this->postJson($publish, ['version' => 0, 'draft_version' => 2])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->postJson($publish, ['version' => 1, 'draft_version' => 2])->assertOk()->assertJsonPath('url', $this->publicRoot.'/studio');
    $snapshot = $this->site->publications()->latest('id')->firstOrFail()->snapshot;
    expect($snapshot['name'])->toBe($first->snapshot['name'])
        ->and($snapshot['pages'][2])->toBe($first->snapshot['pages'][2]);
    $this->get($this->publicRoot.'/studio')->assertOk()->assertSee('New studio draft');
    $this->get($this->publicRoot.'/about')->assertNotFound();
    $this->get($publicImages['about'])->assertNotFound();
    $this->get($publicImages['services'])->assertOk()->assertStreamedContent('services');
    $this->post(publishingDashboardUrl('publications.restore', [$this->site, $first]), ['version' => 2])->assertRedirect();
    $this->get($this->publicRoot.'/about')->assertOk()->assertSee('Live about');
    $this->get($this->publicRoot.'/studio')->assertNotFound();
});

it('publishes site settings without publishing saved page edits', function () {
    $this->post(publishingDashboardUrl('publications.store', $this->site), publicationInput($this->site, $this->home))->assertRedirect();
    $initial = $this->site->publications()->sole()->snapshot;
    $previous = SiteSnapshot::settingsFingerprint($this->site);
    $this->site->update(['name' => 'New site name']);
    $this->home->update(['title' => 'Private page title']);
    $url = publishingDashboardUrl('publications.settings', $this->site);

    $other = User::factory()->create();
    $this->actingAs($other)->post($url, ['version' => 1, 'source' => $previous])->assertNotFound();
    $this->actingAs($this->owner)->post($url, ['version' => 1, 'source' => $previous])->assertSessionHasErrors('source');
    $this->post($url, ['version' => 1, 'source' => SiteSnapshot::settingsFingerprint($this->site)])->assertRedirect();
    $snapshot = $this->site->publications()->latest('id')->firstOrFail()->snapshot;
    expect($snapshot['name'])->toBe('New site name')
        ->and($snapshot['pages'])->toBe($initial['pages']);
});

it('can choose a homepage before publishing is configured', function () {
    $about = addPublishedPage($this->site, 'About', 'about');
    config(['publishing.domain' => null]);
    $this->put(publishingDashboardUrl('pages.homepage', [$this->site, $about]))->assertRedirect();
    expect($this->site->refresh()->homepage_page_id)->toBe($about->id)
        ->and($this->site->public_subdomain)->toBeNull()
        ->and($this->site->live_publication_id)->toBeNull();
    $this->get(publishingDashboardUrl('pages.edit', [$this->site, $this->home]))->assertInertia(fn (Assert $view) => $view
        ->where('publication.homepageId', $about->id));
    $this->put(publishingDashboardUrl('pages.archive', [$this->site, $about]), ['archived' => true])->assertRedirect();
    expect($this->site->refresh()->homepage_page_id)->toBeNull();
});

it('puts server-rendered HTML in a published page and falls back to the browser', function () {
    $endpoint = publishingDashboardUrl('publications.store', $this->site);
    $this->post($endpoint, publicationInput($this->site, $this->home))->assertSessionHasNoErrors();
    auth()->logout();

    // The test environment has no renderer, so the element is left for the browser.
    $this->get($this->publicRoot)->assertOk()->assertSee('<div id="published-site"></div>', false);

    $bundle = tempnam(sys_get_temp_dir(), 'bundle');
    config(['publishing.renderer.node' => 'node', 'publishing.renderer.bundle' => $bundle]);
    Process::fake(['*' => Process::result('<h1>Rendered on the server</h1>')]);
    $this->get($this->publicRoot)->assertOk()->assertSee('<div id="published-site"><h1>Rendered on the server</h1>', false);
    $this->get($this->publicRoot)->assertOk()->assertSee('Rendered on the server');
    Process::assertRanTimes(fn () => true, 1);

    Cache::flush();
    Process::swap(new Factory);
    Process::fake(['*' => Process::result('<p>Half a page', 'boom', 1)]);
    $this->get($this->publicRoot)->assertOk()->assertSee('<div id="published-site"></div>', false)->assertDontSee('Half a page');
    unlink($bundle);
});

it('tells the pages screen what publishing the website would change', function () {
    $screen = publishingDashboardUrl('sites.show', $this->site);
    $publish = publishingDashboardUrl('publications.store', $this->site);
    $this->get($screen)->assertInertia(fn (Assert $view) => $view
        ->where('publishStatus.live', false)
        ->where('publishStatus.changes', []));

    $about = addPublishedPage($this->site, 'Our studio', 'about');
    $this->from($screen)->post($publish, publicationInput($this->site, $this->home))->assertRedirect($screen);
    $this->get($screen)->assertInertia(fn (Assert $view) => $view
        ->where('publishStatus.live', true)
        ->where('publishStatus.changes', []));

    // Saving a draft again without altering it leaves nothing to publish.
    $about->refresh()->forceFill(['draft_version' => $about->draft_version + 1])->save();
    $this->get($screen)->assertInertia(fn (Assert $view) => $view->where('publishStatus.changes', []));

    $this->put(publishingDashboardUrl('pages.update', [$this->site, $about]), ['title' => 'About us', 'slug' => 'about'])->assertRedirect();
    addPublishedPage($this->site, 'Visit', 'visit');
    $this->site->refresh()->forceFill(['name' => 'Studio South', 'homepage_page_id' => $about->id])->save();
    $this->get($screen)->assertInertia(fn (Assert $view) => $view->where('publishStatus.changes', [
        'Updated page: About us', 'New page: Visit', 'Homepage: About us', 'Website name',
    ]));

    $this->from($screen)->post($publish, publicationInput($this->site, $about))->assertRedirect($screen);
    $this->get($screen)->assertInertia(fn (Assert $view) => $view->where('publishStatus.changes', []));

    $this->actingAs(User::factory()->create())->get($screen)->assertNotFound();
});
