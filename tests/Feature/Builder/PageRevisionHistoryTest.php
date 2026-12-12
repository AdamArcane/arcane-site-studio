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
