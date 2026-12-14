<?php

use App\Models\PageRevision;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('records manual draft versions, shows earlier and current content, and preserves the replaced draft on restore', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $page = $site->pages()->sole();
    $params = [$site, $page];
    $document = $page->content;
    $document['content'][0]['props']['heading'] = 'A changed heading';

    $this->putJson(route('pages.draft', $params), ['version' => 1, 'document' => $document])->assertOk();
    $this->putJson(route('pages.draft', $params), ['version' => 1, 'document' => $document])->assertConflict();

    $this->get(route('pages.revisions', $params))->assertInertia(fn (Assert $view) => $view
        ->component('builder/revisions')
        ->where('page.draft_version', 2)
        ->has('revisions.data', 1)
        ->where('revisions.data.0.source', PageRevision::MANUAL));

    $revision = $page->revisions()->sole();
    $this->get(route('page-edits.revision', [...$params, $revision]))->assertInertia(fn (Assert $view) => $view
        ->where('document.content.0.props.heading', 'Studio North')
        ->where('current.document.content.0.props.heading', 'A changed heading'));
    $this->post(route('page-edits.restore', [...$params, $revision]), ['version' => 2])->assertRedirect();
    expect($page->refresh()->content['content'][0]['props']['heading'])->toBe('Studio North')
        ->and($page->revisions()->where('version', 2)->sole()->source)->toBe(PageRevision::RESTORE);

    $this->actingAs(User::factory()->create())->get(route('pages.revisions', $params))->assertNotFound();
});

it('keeps one revision for each stretch of autosaved editing', function () {
    config(['publishing.domain' => 'sites.example.test']);
    $this->freezeTime();
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $page = $site->pages()->sole();
    $version = 1;
    $save = function (string $heading) use ($site, $page, &$version): void {
        $document = $page->refresh()->content;
        $document['content'][0]['props']['heading'] = $heading;
        $this->putJson(route('pages.draft', [$site, $page]), ['version' => $version, 'document' => $document, 'autosave' => true])
            ->assertOk()->assertJson(['version' => ++$version]);
    };
    $history = fn (): array => $page->revisions()->orderBy('version')->get()
        ->map(fn (PageRevision $revision) => $revision->document['content'][0]['props']['heading'])->all();

    $save('First');
    $this->travel(5)->minutes();
    $save('Second');
    expect($history())->toBe(['Studio North']);

    // Ten minutes after the session began, even without a pause.
    $this->travel(5)->minutes();
    $save('Third');
    expect($history())->toBe(['Studio North', 'Second']);

    $this->travel(1)->minutes();
    $this->postJson(route('pages.publish', [$site, $page]), [
        'version' => 0, 'draft_version' => $version, 'subdomain' => 'studio-north', 'homepage' => $page->id,
    ])->assertOk();
    $this->travel(1)->minutes();
    $save('Fourth');
    $save('Fifth');
    expect($history())->toBe(['Studio North', 'Second', 'Third']);

    $this->post(route('page-edits.restore', [$site, $page, $page->revisions()->oldest('id')->first()]), ['version' => $version])
        ->assertRedirect();
    $version++;
    $save('Sixth');
    expect($history())->toBe(['Studio North', 'Second', 'Third', 'Fifth', 'Studio North']);
});
