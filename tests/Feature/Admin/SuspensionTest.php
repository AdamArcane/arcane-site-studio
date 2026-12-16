<?php

use App\Jobs\GenerateAssistantReply;
use App\Jobs\GeneratePage;
use App\Models\AssistantMessage;
use App\Models\Page;
use App\Models\PageGeneration;
use App\Models\Site;
use App\Models\User;
use App\Publishing\SiteSnapshot;
use App\SiteGeneration\AssistantResponder;
use App\SiteGeneration\PageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->withTwoFactor()->create();
    $this->admin->forceFill(['is_admin' => true])->save();
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->home = $this->site->pages()->sole();
    $this->post(dashboardUrl('publications.store', $this->site), goLiveInput($this->site, $this->home))
        ->assertSessionHasNoErrors();
    $this->publicUrl = 'http://studio-north.sites.example.test/';
});

// Visiting a customer host changes the URL root, so build dashboard URLs from the app URL.
function dashboardUrl(string $name, mixed $parameters = []): string
{
    return rtrim((string) config('app.url'), '/').route($name, $parameters, absolute: false);
}

/** @return array<string, mixed> */
function goLiveInput(Site $site, Page $homepage): array
{
    $site->refresh();

    return [
        'subdomain' => 'studio-north',
        'homepage' => $homepage->id,
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => $site->publication_version,
    ];
}

function setSuspension(mixed $test, string $route, mixed $model, bool $suspended): void
{
    $test->actingAs($test->admin)->patch(dashboardUrl($route, $model), ['suspended' => $suspended])
        ->assertSessionHasNoErrors()->assertRedirect();
}

it('lets only admins change suspensions, and never for admins', function (string $route) {
    $model = $route === 'admin.accounts.suspension' ? $this->owner : $this->site;

    auth()->logout();
    $this->patch(dashboardUrl($route, $model), ['suspended' => true])->assertRedirect(dashboardUrl('login'));
    $this->actingAs($this->owner)->patch(dashboardUrl($route, $model), ['suspended' => true])->assertNotFound();
    expect($model->refresh()->suspended_at)->toBeNull();

    $this->actingAs($this->admin)->patch(dashboardUrl('admin.accounts.suspension', $this->admin), ['suspended' => true])
        ->assertForbidden();
    expect($this->admin->refresh()->suspended_at)->toBeNull();
})->with(['admin.accounts.suspension', 'admin.websites.suspension']);

it('signs a suspended account out, keeps it out and takes its websites offline', function () {
    $this->get($this->publicUrl)->assertOk();
    setSuspension($this, 'admin.accounts.suspension', $this->owner, true);

    $this->get($this->publicUrl)->assertNotFound();
    $this->actingAs($this->owner->refresh())->get(dashboardUrl('dashboard'))
        ->assertRedirect(dashboardUrl('login'))
        ->assertSessionHasErrors(['email' => 'This account is suspended.']);
    $this->assertGuest();

    $this->post(dashboardUrl('login.store'), ['email' => $this->owner->email, 'password' => 'password']);
    $this->get(dashboardUrl('dashboard'))->assertRedirect(dashboardUrl('login'));
    $this->assertGuest();

    setSuspension($this, 'admin.accounts.suspension', $this->owner, false);
    $this->get($this->publicUrl)->assertOk();
    $this->actingAs($this->owner->refresh())->get(dashboardUrl('dashboard'))->assertOk();
});

it('refuses JSON requests from a suspended account', function () {
    $this->owner->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($this->owner)->getJson(dashboardUrl('dashboard'))->assertForbidden();
});

it('takes a suspended website offline without locking the owner out', function () {
    $this->actingAs($this->owner)->post(dashboardUrl('sites.store'), ['name' => 'Other']);
    setSuspension($this, 'admin.websites.suspension', $this->site, true);

    $this->get($this->publicUrl)->assertNotFound();
    $this->get($this->publicUrl.'home')->assertNotFound();
    $this->postJson($this->publicUrl.'_contact/home', [])->assertNotFound();

    $this->actingAs($this->owner)->get(dashboardUrl('sites.show', $this->site))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sitePublication.suspended', true)
            ->where('sitePublication.published', false)
            ->where('sitePublication.url', null));
    expect($this->owner->sites()->whereNull('suspended_at')->count())->toBe(1);
    $this->get(dashboardUrl('publications.index', $this->site))->assertInertia(fn (Assert $page) => $page
        ->whereNot('site.suspended_at', null));

    setSuspension($this, 'admin.websites.suspension', $this->site, false);
    $this->get($this->publicUrl)->assertOk();
});

it('blocks every way of publishing a suspended website but allows unpublishing', function () {
    $publication = $this->site->publications()->sole();
    $this->site->forceFill(['suspended_at' => now()])->save();
    $this->actingAs($this->owner);
    $input = goLiveInput($this->site, $this->home);
    $message = ['publication' => 'This website is suspended and cannot be published.'];

    $this->post(dashboardUrl('publications.store', $this->site), $input)->assertSessionHasErrors($message);
    $this->post(dashboardUrl('publications.restore', [$this->site, $publication]), $input)->assertSessionHasErrors($message);
    $this->post(dashboardUrl('publications.settings', $this->site), [
        'version' => $input['version'], 'source' => SiteSnapshot::settingsFingerprint($this->site),
    ])->assertSessionHasErrors($message);
    $this->postJson(dashboardUrl('pages.publish', [$this->site, $this->home]), [
        'version' => $input['version'], 'draft_version' => $this->home->refresh()->draft_version,
    ])->assertUnprocessable()->assertJsonValidationErrors('publication');
    expect($this->site->publications()->count())->toBe(1);

    $this->delete(dashboardUrl('publications.destroy', $this->site), ['version' => $input['version']])
        ->assertSessionHasNoErrors();
    expect($this->site->refresh()->live_publication_id)->toBeNull();
});

it('refuses new AI requests and skips queued ones for a suspended website', function () {
    config(['services.openai.key' => 'test-key']);
    $this->mock(PageGenerator::class)->shouldNotReceive('generate');
    $this->mock(AssistantResponder::class)->shouldNotReceive('respond');
    $queuedSite = $this->site->pageGenerations()->create([
        'idempotency_key' => fake()->uuid(), 'title' => 'About', 'slug' => 'about', 'status' => PageGeneration::QUEUED,
    ]);
    $queuedTurn = $this->home->assistantMessages()->create([
        'site_id' => $this->site->id, 'request_key' => fake()->uuid(), 'message' => 'Change', 'can_edit' => true,
        'status' => AssistantMessage::QUEUED, 'source_document' => ['root' => [], 'content' => []],
    ]);
    $this->site->forceFill(['suspended_at' => now(), 'website_brief' => 'A studio.'])->save();
    $this->actingAs($this->owner);

    $this->post(dashboardUrl('page-generations.store', $this->site), ['title' => 'About', 'slug' => 'about-us', 'request_key' => fake()->uuid()])
        ->assertSessionHasErrors('generation');
    $this->postJson(dashboardUrl('assistant.store', [$this->site, $this->home]), [
        'message' => 'Change', 'request_key' => fake()->uuid(), 'version' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('message');

    app()->call([new GeneratePage($queuedSite->id), 'handle']);
    app()->call([new GenerateAssistantReply($queuedTurn->id), 'handle']);

    expect($queuedSite->refresh()->status)->toBe(PageGeneration::FAILED)
        ->and($queuedTurn->refresh()->status)->toBe(AssistantMessage::FAILED);
});

it('shows suspension state in the admin lists', function () {
    $this->site->forceFill(['suspended_at' => now()])->save();
    $this->owner->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($this->admin)->get(dashboardUrl('admin.websites'))->assertInertia(fn (Assert $page) => $page
        ->where('websites.data.0.suspended', true)
        ->where('websites.data.0.owner_suspended', true)
        ->where('websites.data.0.url', null));
    $this->get(dashboardUrl('admin.accounts'))->assertInertia(fn (Assert $page) => $page
        ->where('accounts.data.0.suspended', true));
});
