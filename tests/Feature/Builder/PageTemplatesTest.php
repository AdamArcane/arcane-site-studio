<?php

use App\Models\User;
use App\Rules\PuckDocument;
use App\SiteDesign\PageTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;

uses(RefreshDatabase::class);

it('creates each template as a validated private editable page', function (string $type) {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $this->actingAs($owner)->post(route('pages.store', $site), [
        'title' => 'My page', 'slug' => 'my-page', 'template' => $type,
    ])->assertRedirect();

    $page = $site->pages()->sole();
    expect($page->content['content'])->not->toBeEmpty()
        ->and($page->draft_version)->toBe(1)
        ->and($site->live_publication_id)->toBeNull();
    Validator::validate(['document' => $page->content], ['document' => [new PuckDocument($site)]]);
    $this->get(route('pages.edit', [$site, $page]))->assertOk();
})->with(array_keys(PageTemplates::TYPES));

it('rejects unknown templates and access to another owner’s site', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $this->actingAs($owner)->postJson(route('pages.store', $site), [
        'title' => 'Page', 'slug' => 'page', 'template' => 'unknown',
    ])->assertUnprocessable()->assertJsonValidationErrors('template');
    $this->actingAs(User::factory()->create())->postJson(route('pages.store', $site), [
        'title' => 'Page', 'slug' => 'page', 'template' => 'home',
    ])->assertNotFound();
    expect($site->pages()->count())->toBe(0);
});

it('lists page templates on the website pages screen', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $this->actingAs($owner)->get(route('sites.show', $site))->assertInertia(
        fn ($page) => $page->has('pageTemplates', count(PageTemplates::TYPES)),
    );
});
