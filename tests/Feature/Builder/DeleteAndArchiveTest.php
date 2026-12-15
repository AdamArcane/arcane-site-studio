<?php

use App\Jobs\GeneratePage;
use App\Models\PageGeneration;
use App\Models\User;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\SiteImageStorage;
use App\SiteGeneration\PageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        'title' => 'About', 'slug' => 'about', 'content' => ['root' => [], 'content' => []],
    ]);
    $this->publish = function (): void {
        $this->postJson(route('pages.publish', [$this->site, $this->about]), [
            'version' => 0, 'draft_version' => 1, 'subdomain' => 'studio-north',
            'homepage' => $this->home->id, 'homepage_version' => 1,
        ])->assertOk();
    };
    $this->archive = fn ($page, bool $archived = true) => $this->put(route('pages.archive', [$this->site, $page]), ['archived' => $archived]);
    $this->upload = function (): string {
        $this->post(route('site-media.store', $this->site), ['image' => UploadedFile::fake()->image('team.png', 20, 20)])
            ->assertSessionHasNoErrors();

        return $this->site->images()->latest('id')->firstOrFail()->id;
    };
    $this->useImage = fn ($page, string $id) => $page->forceFill(['content' => ['root' => [], 'content' => [[
        'type' => 'Image', 'props' => ['id' => 'picture', 'assetId' => $id],
    ]]]])->save();
});

it('archives a page off the website and out of editing, then restores it unpublished', function () {
    ($this->publish)();

    ($this->archive)($this->about)->assertSessionHasNoErrors();

    $live = $this->site->publications()->findOrFail($this->site->refresh()->live_publication_id);
    expect(array_column($live->snapshot['pages'], 'slug'))->toBe(['home'])
        ->and($this->site->pages()->pluck('slug')->all())->toBe(['home']);
    $this->get('http://studio-north.sites.example.test/about')->assertNotFound();
    $dashboard = rtrim((string) config('app.url'), '/');
    $path = fn (string $name, mixed $parameters) => $dashboard.route($name, $parameters, absolute: false);
    $this->get($path('pages.edit', [$this->site, $this->about]))->assertNotFound();
    $this->get($path('pages.preview', [$this->site, $this->about]))->assertNotFound();
    $this->get($path('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view->has('pages.data', 1));
    $this->get($path('sites.show', ['site' => $this->site, 'archived' => 1]))->assertInertia(fn (Assert $view) => $view
        ->where('archived', true)->where('pages.data.0.slug', 'about'));

    $this->put($path('pages.archive', [$this->site, $this->about]), ['archived' => false])->assertSessionHasNoErrors();
    expect($this->site->pages()->oldest('id')->pluck('slug')->all())->toBe(['home', 'about']);
    $this->get('http://studio-north.sites.example.test/about')->assertNotFound();
});

it('keeps the live homepage from being archived', function () {
    ($this->publish)();

    ($this->archive)($this->home)->assertSessionHasErrors('page');
    expect($this->home->fresh()->trashed())->toBeFalse();
});

it('leaves archived pages out when publishing everything and can delete them for good', function () {
    ($this->archive)($this->about);
    $this->site->refresh();
    $this->post(route('publications.store', $this->site), [
        'subdomain' => 'studio-north', 'homepage' => $this->home->id, 'version' => 0,
        'source' => SiteSnapshot::fingerprint($this->site, $this->site->pages()->oldest('id')->get()),
    ])->assertSessionHasNoErrors();
    expect(array_column($this->site->publications()->sole()->snapshot['pages'], 'slug'))->toBe(['home']);

    $this->delete(rtrim((string) config('app.url'), '/').route('pages.destroy', [$this->site, $this->about], false))
        ->assertSessionHasNoErrors();
    expect($this->site->pages()->withTrashed()->count())->toBe(1);
});

it('does not let a new or generated page take an archived URL', function () {
    ($this->archive)($this->about);

    $this->post(route('pages.store', $this->site), ['title' => 'Again', 'slug' => 'about'])->assertSessionHasErrors('slug');

    $this->site->update(['website_brief' => 'A studio.']);
    $this->post(route('page-generations.store', $this->site), [
        'title' => 'About', 'slug' => 'about', 'request_key' => fake()->uuid(),
    ])->assertSessionHasErrors('slug');

    // The path can also be taken by an archive while a request waits in the queue.
    $section = ['type' => 'Text', 'heading' => 'Hi', 'body' => 'Body', 'linkLabel' => null, 'linkUrl' => null, 'items' => []];
    $this->mock(PageGenerator::class)->shouldReceive('generate')->once()->andReturn(['sections' => [$section]]);
    $generation = $this->site->pageGenerations()->create([
        'idempotency_key' => fake()->uuid(), 'title' => 'About', 'slug' => 'about', 'status' => PageGeneration::QUEUED,
    ]);
    app()->call([new GeneratePage($generation->id), 'handle']);

    expect($generation->refresh()->status)->toBe(PageGeneration::FAILED)
        ->and($this->site->pages()->pluck('slug')->all())->toBe(['home']);
});

it('deletes a contact message', function () {
    $message = $this->site->contactSubmissions()->create([
        'publication_id' => 1, 'page_title' => 'Home', 'form_heading' => 'Say hello',
        'name' => 'Pat', 'email' => 'pat@example.test', 'message' => 'Hi',
    ]);

    $this->delete(route('contact-inbox.destroy', [$this->site, $message]))->assertSessionHasNoErrors();
    expect($this->site->contactSubmissions()->exists())->toBeFalse();
});

it('refuses to delete an image that a page or the header still shows', function () {
    $id = ($this->upload)();
    ($this->useImage)($this->about, $id);
    ($this->archive)($this->about);
    $this->site->forceFill(['chrome' => ['logoId' => $id]])->save();

    $this->delete(route('site-media.destroy', [$this->site, $id]))->assertSessionHasErrors([
        'image' => 'Still used by the header logo, the archived page “About”. Remove it there first.',
    ]);
    expect($this->site->images()->count())->toBe(1);
});

it('deletes an unused image and will not restore a publication that needs it', function () {
    $id = ($this->upload)();
    ($this->useImage)($this->about, $id);
    ($this->publish)();
    $withImage = $this->site->publications()->sole();
    $file = SiteImageStorage::path($this->site, $id);

    $this->delete(route('site-media.destroy', [$this->site, $id]))->assertSessionHasErrors('image');

    $this->about->forceFill(['content' => ['root' => [], 'content' => []]])->save();
    $this->delete(route('publications.destroy', $this->site), ['version' => 1]);
    $this->delete(route('site-media.destroy', [$this->site, $id]))->assertSessionHasNoErrors();

    expect($this->site->images()->exists())->toBeFalse();
    Storage::disk('site-media')->assertMissing($file);
    $this->post(route('publications.restore', [$this->site, $withImage]), ['version' => 2])
        ->assertSessionHasErrors('publication');
});

it('keeps every new action inside the owner’s account', function () {
    $id = ($this->upload)();
    $message = $this->site->contactSubmissions()->create([
        'publication_id' => 1, 'page_title' => 'Home', 'form_heading' => 'Say hello',
        'name' => 'Pat', 'email' => 'pat@example.test', 'message' => 'Hi',
    ]);
    $this->actingAs(User::factory()->create());

    $this->put(route('pages.archive', [$this->site, $this->about]), ['archived' => true])->assertNotFound();
    $this->delete(route('pages.destroy', [$this->site, $this->about]))->assertNotFound();
    $this->delete(route('contact-inbox.destroy', [$this->site, $message]))->assertNotFound();
    $this->delete(route('site-media.destroy', [$this->site, $id]))->assertNotFound();

    // Nor through a website of their own.
    $this->post(route('sites.store'), ['name' => 'Other']);
    $other = auth()->user()->sites()->sole();
    $this->put(route('pages.archive', [$other, $this->about]), ['archived' => true])->assertNotFound();
    $this->delete(route('contact-inbox.destroy', [$other, $message]))->assertNotFound();
    $this->delete(route('site-media.destroy', [$other, $id]))->assertNotFound();

    expect($this->about->fresh()->trashed())->toBeFalse()
        ->and($this->site->contactSubmissions()->count())->toBe(1)
        ->and($this->site->images()->count())->toBe(1);
});
