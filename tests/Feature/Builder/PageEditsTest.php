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

function fakePageEdit(?array $sections = null, array $fieldEdits = []): void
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
                'text' => json_encode(['sections' => $sections, 'field_edits' => $fieldEdits], JSON_THROW_ON_ERROR),
            ]]],
        ],
    ])]);
}

function runPageEdit(PageEditProposal $proposal): void
{
    (new GeneratePageEdit($proposal->id))->handle(app(PageEditGenerator::class));
}

it('queues an editor request against the saved version and returns its status as JSON', function () {
    $url = route('page-edits.index', $this->params);
    $key = $this->getJson($url)->assertOk()
        ->assertJsonPath('generationAvailable', true)
        ->assertJsonPath('proposals', [])
        ->json('requestKey');
    $input = [...$this->input, 'request_key' => $key];

    $this->postJson($url, [...$input, 'version' => 2])->assertUnprocessable()
        ->assertJsonValidationErrors('version');
    $result = $this->postJson($url, $input)->assertOk()
        ->assertJsonPath('proposal.status', PageEditProposal::QUEUED)
        ->assertJsonPath('proposal.source_version', 1)
        ->json();
    expect($result['requestKey'])->not->toBe($key);
    $this->postJson($url, $input)->assertOk()
        ->assertJsonPath('proposal.id', $result['proposal']['id']);
    Bus::assertDispatchedTimes(GeneratePageEdit::class);

    fakePageEdit();
    runPageEdit($this->draft->editProposals()->sole());
    $this->getJson($url)->assertOk()
        ->assertJsonPath('proposals.0.id', $result['proposal']['id'])
        ->assertJsonPath('proposals.0.status', PageEditProposal::READY);

    $this->actingAs(User::factory()->create());
    $this->getJson($url)->assertNotFound();
    $this->postJson($url, $input)->assertNotFound();
});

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
        && sortKeys(json_decode($request['input'], true)) === sortKeys([
            'edit_request' => 'Shorten the headline.',
            'saved_sections' => $this->draft->content['content'],
            'editable_fields' => [],
        ]));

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

it('edits nested copy while preserving additional blocks and their settings', function () {
    $block = ['type' => 'Columns', 'props' => [
        'id' => 'custom-layout',
        'width' => 'right',
        'left' => [['type' => 'Text', 'props' => ['id' => 'opening', 'heading' => 'Custom layout text', 'body' => null]]],
        'right' => [],
    ]];
    $source = $this->draft->content;
    $source['content'][0]['props']['presentation'] = ['tone' => 'accent', 'anchor' => 'studio'];
    $source['content'][0]['props']['contentStyle'] = ['headingSize' => 64, 'bodyColor' => '#ffffff'];
    $source['content'][] = $block;
    $source['content'][] = ['type' => 'CallToAction', 'props' => [
        'id' => 'book', 'heading' => 'Book a class', 'body' => null, 'linkLabel' => 'Book', 'linkUrl' => '/classes',
        'linkIcon' => 'lucide:Calendar',
        'ctaStyle' => ['buttonRadius' => 20, 'iconDirection' => 'row-reverse'],
    ]];
    $this->draft->update(['content' => $source]);
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();

    fakePageEdit([
        ['type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'Preserve', 'existingId' => 'custom-layout', 'heading' => 'Columns', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'CallToAction', 'existingId' => 'book', 'heading' => 'Book a ceramics class', 'body' => null, 'linkLabel' => 'Book', 'linkUrl' => '/classes'],
    ], [['blockId' => 'opening', 'field' => 'heading', 'value' => 'Updated layout text']]);

    runPageEdit($proposal);
    Http::assertSent(fn (Request $request) => ! array_key_exists('contentStyle', json_decode($request['input'], true)['saved_sections'][0]['props']));
    Http::assertSent(fn (Request $request) => json_decode($request['input'], true)['saved_sections'][1] === [
        'type' => 'Preserve',
        'props' => ['id' => 'custom-layout', 'heading' => 'Columns', 'body' => null],
    ]);
    Http::assertSent(fn (Request $request) => array_intersect_key(
        json_decode($request['input'], true)['saved_sections'][2]['props'],
        ['linkIcon' => true, 'ctaStyle' => true],
    ) === []);
    expect($proposal->refresh()->status)->toBe(PageEditProposal::READY)
        ->and(sortKeys($proposal->document['content'][0]['props']['presentation']))->toBe(sortKeys(['tone' => 'accent', 'anchor' => 'studio']))
        ->and(sortKeys($proposal->document['content'][0]['props']['contentStyle']))->toBe(sortKeys(['headingSize' => 64, 'bodyColor' => '#ffffff']))
        ->and($proposal->document['content'][1]['props']['left'][0]['props']['heading'])->toBe('Updated layout text')
        ->and($proposal->document['content'][1]['props']['width'])->toBe('right')
        ->and($proposal->document['content'][2]['props']['heading'])->toBe('Book a ceramics class')
        ->and($proposal->document['content'][2]['props']['linkIcon'])->toBe('lucide:Calendar')
        ->and($proposal->document['content'][2]['props']['ctaStyle'])->toBe(['buttonRadius' => 20, 'iconDirection' => 'row-reverse']);
});

it('preserves formatted bodies while allowing AI edits to their headings', function () {
    $html = '<p><strong>Formatted studio copy</strong></p>';
    $text = fn (string $id) => ['type' => 'Text', 'props' => ['id' => $id, 'heading' => 'Studio', 'body' => null, 'bodyHtml' => $html]];
    $this->draft->update(['content' => ['root' => [], 'content' => [
        $text('section'),
        ['type' => 'Columns', 'props' => ['id' => 'columns', 'width' => 'equal', 'left' => [$text('widget')], 'right' => []]],
    ]]]);
    $this->post(route('page-edits.store', $this->params), $this->input)->assertRedirect();
    $proposal = $this->draft->editProposals()->sole();
    fakePageEdit([
        ['type' => 'Preserve', 'existingId' => 'section', 'heading' => 'Studio', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'Preserve', 'existingId' => 'columns', 'heading' => 'Columns', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
    ], [
        ['blockId' => 'section', 'field' => 'heading', 'value' => 'About the studio'],
        ['blockId' => 'widget', 'field' => 'heading', 'value' => 'Visit us'],
    ]);

    runPageEdit($proposal);
    Http::assertSent(function (Request $request) {
        $input = json_decode($request['input'], true);

        return ! str_contains($request['input'], 'Formatted studio copy')
            && array_column($input['editable_fields'], 'field') === ['heading', 'heading'];
    });
    expect($proposal->refresh()->status)->toBe(PageEditProposal::READY)
        ->and($proposal->document['content'][0]['props']['heading'])->toBe('About the studio')
        ->and($proposal->document['content'][0]['props']['bodyHtml'])->toBe($html)
        ->and($proposal->document['content'][1]['props']['left'][0]['props']['heading'])->toBe('Visit us')
        ->and($proposal->document['content'][1]['props']['left'][0]['props']['bodyHtml'])->toBe($html);
});

it('edits list copy without exposing or modifying image references and destinations', function () {
    $image = $this->site->images()->create(['name' => 'studio.webp', 'mime_type' => 'image/webp']);
    $block = ['type' => 'Services', 'props' => [
        'id' => 'services', 'heading' => 'Our services', 'body' => null,
        'items' => [['title' => 'Pottery', 'body' => 'Classes', 'price' => '$20', 'url' => '/classes', 'linkLabel' => 'Learn more', 'assetId' => $image->id, 'alt' => 'Studio']],
    ]];
    $this->draft->update(['content' => ['root' => [], 'content' => [$block]]]);
    $this->post(route('page-edits.store', $this->params), $this->input);
    $proposal = $this->draft->editProposals()->sole();
    fakePageEdit([['type' => 'Preserve', 'existingId' => 'services', 'heading' => 'Services', 'body' => null, 'linkLabel' => null, 'linkUrl' => null]], [
        ['blockId' => 'services', 'field' => 'items.0.title', 'value' => 'Ceramics'],
    ]);
    runPageEdit($proposal);
    Http::assertSent(function (Request $request) use ($image) {
        $input = json_decode($request['input'], true);

        return ! str_contains($request['input'], $image->id)
            && ! str_contains($request['input'], '/classes')
            && collect($input['editable_fields'])->contains(fn ($field) => $field['field'] === 'items.0.title' && $field['value'] === 'Pottery');
    });
    $item = $proposal->refresh()->document['content'][0]['props']['items'][0];
    expect($proposal->status)->toBe(PageEditProposal::READY)
        ->and($item['title'])->toBe('Ceramics')
        ->and($item['assetId'])->toBe($image->id)
        ->and($item['url'])->toBe('/classes')
        ->and($item['alt'])->toBe('Studio');
});

it('rejects attempts to edit protected fields', function () {
    $this->draft->update(['content' => ['root' => [], 'content' => [[
        'type' => 'ClickToCall', 'props' => ['id' => 'call', 'label' => 'Call us', 'phone' => '555-123-4567'],
    ]]]]);
    $this->post(route('page-edits.store', $this->params), $this->input);
    $proposal = $this->draft->editProposals()->sole();
    fakePageEdit([['type' => 'Preserve', 'existingId' => 'call', 'heading' => 'ClickToCall', 'body' => null, 'linkLabel' => null, 'linkUrl' => null]], [
        ['blockId' => 'call', 'field' => 'phone', 'value' => '555-999-9999'],
    ]);
    runPageEdit($proposal);
    expect($proposal->refresh()->status)->toBe(PageEditProposal::FAILED)
        ->and($proposal->document)->toBeNull();
});
