<?php

use App\Jobs\GeneratePageEdit;
use App\Models\PageEditProposal;
use App\Models\User;
use App\SiteGeneration\PageEditGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.openai.key' => 'fake-test-key']);
    Bus::fake([GeneratePageEdit::class]);
    Http::preventStrayRequests();

    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->draft = $this->site->pages()->sole();
    $this->draft->update(['content' => [
        'root' => [],
        'content' => [
            ['type' => 'Hero', 'props' => ['id' => 'hero-1', 'heading' => 'Learn ceramics with us', 'body' => 'Local workshops.']],
        ],
    ]]);
    $this->params = [$this->site, $this->draft];
    $this->input = ['instruction' => 'Shorten the headline.', 'version' => 1, 'request_key' => (string) Str::uuid()];
});

function fakePageEdit(?array $sections = null): void
{
    $sections ??= [[
        'type' => 'Hero',
        'existingId' => 'hero-1',
        'heading' => 'Learn ceramics',
        'body' => 'Local workshops.',
        'linkLabel' => null,
        'linkUrl' => null,
    ]];

    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed',
        'output' => [
            ['type' => 'message', 'content' => [[
                'type' => 'output_text',
                'text' => json_encode(['sections' => $sections], JSON_THROW_ON_ERROR),
            ]]],
        ],
    ])]);
}

function runPageEdit(PageEditProposal $proposal): void
{
    (new GeneratePageEdit($proposal->id))->handle(app(PageEditGenerator::class));
}

it('reviews a queued edit privately, applies the saved review once and restores through revision history', function () {
    $this->get(route('page-edits.index', $this->params))->assertInertia(fn (Assert $view) => $view
        ->component('page-edits/index')->where('revisions.data', [])->where('page.draft_version', 1));
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();
    $params = [...$this->params, $proposal];
    $show = route('page-edits.show', $params);

    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect($show);
    Bus::assertDispatchedTimes(GeneratePageEdit::class);
    $this->post(route('page-edits.apply', $params), ['version' => 1])->assertSessionHasErrors('version');

    fakePageEdit();
    runPageEdit($proposal);
    runPageEdit($proposal);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['store'] === false
        && $request['text']['format']['name'] === 'arcane_page_edit'
        && $request['text']['format']['strict'] === true
        && json_decode($request['input'], true) === [
            'edit_request' => 'Shorten the headline.',
            'saved_sections' => $this->draft->content['content'],
        ]);

    $this->get($show)->assertInertia(fn (Assert $view) => $view
        ->component('page-edits/show')->where('proposal.status', PageEditProposal::READY));
    $this->get(route('page-edits.edit', $params))->assertInertia(fn (Assert $view) => $view
        ->component('builder/page-edit-proposal')
        ->where('document.content.0.props.id', 'hero-1')
        ->where('document.content.0.props.heading', 'Learn ceramics'));

    $review = $proposal->refresh()->document;
    $review['content'][0]['props']['heading'] = 'Ceramics workshops';
    $endpoint = route('page-edits.draft', $params);
    $this->putJson($endpoint, ['document' => $review, 'version' => 1])->assertOk()->assertJsonPath('version', 2);
    $this->putJson($endpoint, ['document' => $review, 'version' => 1])->assertConflict();
    $this->post(route('page-edits.apply', $params), ['version' => 1])->assertSessionHasErrors('version');
    expect($this->draft->refresh()->content['content'][0]['props']['heading'])->toBe('Learn ceramics with us')
        ->and($this->draft->revisions()->exists())->toBeFalse();

    $this->post(route('page-edits.apply', $params), ['version' => 2])->assertRedirect($show);
    $this->post(route('page-edits.apply', $params), ['version' => 2])->assertRedirect($show);
    $this->putJson($endpoint, ['document' => $review, 'version' => 2])->assertConflict();
    expect($this->draft->refresh()->draft_version)->toBe(2)
        ->and($this->draft->title)->toBe('Home')
        ->and($this->draft->content['content'][0]['props']['heading'])->toBe('Ceramics workshops');

    $revision = $this->draft->revisions()->sole();
    $revisionParams = [...$this->params, $revision];
    $this->get(route('page-edits.revision', $revisionParams))->assertInertia(fn (Assert $view) => $view
        ->component('page-edits/revision')
        ->where('revision.version', 1)
        ->where('document.content.0.props.heading', 'Learn ceramics with us'));
    $this->post(route('page-edits.restore', $revisionParams), ['version' => 1])->assertSessionHasErrors('version');
    $this->post(route('page-edits.restore', $revisionParams), ['version' => 2])
        ->assertRedirect(route('pages.edit', $this->params));

    expect($this->draft->refresh()->draft_version)->toBe(3)
        ->and($this->draft->content['content'][0]['props']['heading'])->toBe('Learn ceramics with us')
        ->and($this->draft->revisions()->where('version', 2)->sole()->document['content'][0]['props']['heading'])->toBe('Ceramics workshops');
});

it('generates against the requested snapshot and rejects apply after a newer draft save', function () {
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();

    $manual = $this->draft->content;
    $manual['content'][0]['props']['heading'] = 'A newer manual draft';
    $this->putJson(route('pages.draft', $this->params), ['document' => $manual, 'version' => 1])->assertOk();
    $this->post(route('page-edits.store', $this->params), [
        ...$this->input,
        'request_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('version');

    fakePageEdit();
    runPageEdit($proposal);
    Http::assertSent(fn (Request $request) => json_decode($request['input'], true)['saved_sections'][0]['props']['heading'] === 'Learn ceramics with us');
    $this->post(route('page-edits.apply', [...$this->params, $proposal]), ['version' => 1])
        ->assertSessionHasErrors('version');

    expect($this->draft->refresh()->content['content'][0]['props']['heading'])->toBe('A newer manual draft')
        ->and($this->draft->revisions()->sole()->source)->toBe('manual');
});

it('rejects invalid generated sections and blocks new requests without a provider key', function () {
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();
    fakePageEdit([[
        'type' => 'CallToAction',
        'existingId' => 'hero-1',
        'heading' => 'Learn ceramics',
        'body' => null,
        'linkLabel' => 'Sign up',
        'linkUrl' => 'http://example.com',
    ]]);
    runPageEdit($proposal);

    expect($proposal->refresh()->status)->toBe(PageEditProposal::FAILED)
        ->and($proposal->document)->toBeNull()
        ->and($this->draft->refresh()->draft_version)->toBe(1);

    config(['services.openai.key' => null]);
    $this->post(route('page-edits.store', $this->params), [
        ...$this->input,
        'request_key' => (string) Str::uuid(),
    ])->assertSessionHasErrors('instruction');
    expect($this->draft->editProposals()->count())->toBe(1);
});

it('scopes both proposals and revisions to their parent page and authenticated owner', function () {
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();
    $revision = $this->draft->revisions()->create(['version' => 1, 'document' => $this->draft->content]);
    $sibling = $this->site->pages()->create(['title' => 'Other', 'slug' => 'other', 'content' => $this->draft->content]);
    $otherSite = $this->owner->sites()->create(['name' => 'Other site']);

    $this->get(route('page-edits.index', [$otherSite, $this->draft]))->assertNotFound();
    $this->get(route('page-edits.show', [$this->site, $sibling, $proposal]))->assertNotFound();
    $this->post(route('page-edits.restore', [$this->site, $sibling, $revision]), ['version' => 1])->assertNotFound();

    $this->actingAs(User::factory()->create());
    foreach ([
        ['GET', 'index', $this->params],
        ['POST', 'store', $this->params],
        ['GET', 'show', [...$this->params, $proposal]],
        ['GET', 'edit', [...$this->params, $proposal]],
        ['PUT', 'draft', [...$this->params, $proposal]],
        ['POST', 'apply', [...$this->params, $proposal]],
        ['GET', 'revision', [...$this->params, $revision]],
        ['POST', 'restore', [...$this->params, $revision]],
    ] as [$method, $action, $params]) {
        $this->json($method, route('page-edits.'.$action, $params))->assertNotFound();
    }
});

it('preserves an existing image reference without sending its metadata to the edit provider', function () {
    $image = $this->site->images()->create(['name' => 'studio.webp', 'mime_type' => 'image/webp']);
    $source = ['root' => [], 'content' => [[
        'type' => 'ImageText',
        'props' => [
            'id' => 'studio-info',
            'heading' => 'Learn ceramics with us',
            'body' => 'Local workshops.',
            'assetId' => $image->id,
            'alt' => 'Pottery studio',
        ],
    ]]];
    $this->draft->update(['content' => $source]);
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();

    fakePageEdit([[
        'type' => 'ImageText',
        'existingId' => 'studio-info',
        'heading' => 'Learn ceramics',
        'body' => 'Local workshops.',
        'linkLabel' => null,
        'linkUrl' => null,
    ]]);
    runPageEdit($proposal);

    Http::assertSent(function (Request $request) {
        $props = json_decode($request['input'], true)['saved_sections'][0]['props'];

        return ! array_key_exists('assetId', $props) && ! array_key_exists('alt', $props);
    });
    expect($proposal->refresh()->status)->toBe(PageEditProposal::READY)
        ->and($proposal->document['content'][0]['props']['assetId'])->toBe($image->id)
        ->and($proposal->document['content'][0]['props']['alt'])->toBe('Pottery studio')
        ->and($proposal->document['content'][0]['props']['heading'])->toBe('Learn ceramics');
});

it('keeps additional blocks intact in an AI edit and sends only preservation placeholders', function () {
    $block = ['type' => 'Columns', 'props' => [
        'id' => 'custom-layout',
        'width' => 'right',
        'left' => [['type' => 'Text', 'props' => ['id' => 'opening', 'heading' => 'Custom layout text', 'body' => null]]],
        'right' => [],
    ]];
    $source = $this->draft->content;
    $source['content'][] = $block;
    $this->draft->update(['content' => $source]);
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();

    fakePageEdit([
        ['type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'Preserve', 'existingId' => 'custom-layout', 'heading' => 'Columns', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
    ]);

    runPageEdit($proposal);
    Http::assertSent(fn (Request $request) => json_decode($request['input'], true)['saved_sections'][1] === [
        'type' => 'Preserve',
        'props' => ['id' => 'custom-layout', 'heading' => 'Columns', 'body' => null],
    ]);
    expect($proposal->refresh()->status)->toBe(PageEditProposal::READY)
        ->and($proposal->document['content'][1])->toBe($block);
});
