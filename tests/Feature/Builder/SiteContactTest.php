<?php

use App\Models\User;
use App\Publishing\SiteSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();
    $this->endpoint = 'http://pottery.sites.example.test/_contact/home';
    $this->inbox = route('contact-inbox.index', $this->site);
    $this->publish = route('publications.store', $this->site);
    $this->offline = route('publications.destroy', $this->site);
    $this->document = ['root' => [], 'content' => [[
        'type' => 'ContactForm',
        'props' => ['id' => 'questions', 'heading' => 'Ask about workshops', 'body' => null],
    ]]];
    $this->draft = route('pages.draft', [$this->site, $this->page]);
    $this->putJson($this->draft, ['document' => $this->document, 'version' => 1])->assertOk();
});

function publishContactDraft(): int
{
    $site = test()->site->refresh();

    test()->post(test()->publish, [
        'subdomain' => 'pottery',
        'homepage' => test()->page->id,
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => $site->publication_version,
    ])->assertRedirect();

    return $site->refresh()->live_publication_id;
}

function contactPayload(int $publication): array
{
    return [
        'publication' => $publication,
        'form' => 'questions',
        'name' => 'Alex Visitor',
        'email' => 'alex@example.test',
        'message' => 'Are Saturday workshops available?',
    ];
}

it('accepts visitor messages only on a published form and shows them to the site owner', function () {
    $this->postJson($this->endpoint, contactPayload(1))->assertNotFound();
    $publication = publishContactDraft();
    auth()->logout();

    $this->postJson($this->endpoint, contactPayload($publication), ['Origin' => 'https://other.example.test'])->assertForbidden();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'email' => 'invalid'])->assertUnprocessable();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'form' => 'unknown'])->assertNotFound();
    $this->postJson($this->endpoint, [...contactPayload($publication), 'website' => 'spam'])->assertCreated();
    $this->postJson($this->endpoint, contactPayload($publication))->assertCreated()
        ->assertJsonPath('message', 'Message received.')->assertHeaderMissing('Set-Cookie');

    $message = $this->site->contactSubmissions()->sole();
    expect($message->page_title)->toBe('Home')->and($message->publication_id)->toBe($publication);
    $this->get($this->inbox)->assertRedirect();
    $this->actingAs(User::factory()->create())->get($this->inbox)->assertNotFound();
    $response = $this->actingAs($this->owner)->get($this->inbox)
        ->assertInertia(fn (Assert $view) => $view
            ->component('sites/contact-inbox')
            ->where('submissions.data.0.name', 'Alex Visitor')
            ->where('submissions.data.0.message', 'Are Saturday workshops available?'));
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('keeps submissions scoped to the live publication and disables forms after unpublish', function () {
    $original = publishContactDraft();
    $this->putJson($this->draft, ['version' => 2, 'document' => ['root' => [], 'content' => []]])->assertOk();
    $this->postJson($this->endpoint, contactPayload($original))->assertCreated();

    $updated = publishContactDraft();
    $this->postJson($this->endpoint, contactPayload($original))->assertConflict();
    $this->postJson($this->endpoint, contactPayload($updated))->assertNotFound();
    $this->delete($this->offline, ['version' => 2])->assertRedirect();
    $this->postJson($this->endpoint, contactPayload($original))->assertNotFound();
    expect($this->site->contactSubmissions()->count())->toBe(1);
});

it('limits rapid public contact submissions', function () {
    $publication = publishContactDraft();
    for ($attempt = 0; $attempt < 8; $attempt++) {
        $this->postJson($this->endpoint, [...contactPayload($publication), 'website' => 'spam'])->assertCreated();
    }
    $this->postJson($this->endpoint, contactPayload($publication))->assertTooManyRequests();
    expect($this->site->contactSubmissions()->exists())->toBeFalse();
});
