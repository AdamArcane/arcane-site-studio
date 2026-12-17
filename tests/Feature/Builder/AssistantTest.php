<?php

use App\Billing\AiAllowance;
use App\Jobs\GenerateAssistantReply;
use App\Models\AssistantMessage;
use App\Models\User;
use App\SiteGeneration\AssistantBlocks;
use App\SiteGeneration\AssistantResponder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.openai.key' => 'fake-test-key']);
    Bus::fake([GenerateAssistantReply::class]);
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
    $this->url = route('assistant.index', $this->params);
});

function fakeReply(?array $sections = null, array $fieldEdits = [], string $reply = 'Done.', bool $changePage = true): void
{
    $sections ??= [[
        'type' => 'Hero',
        'existingId' => 'hero-1',
        'heading' => 'Learn ceramics',
        'body' => 'Local workshops.',
        'linkLabel' => null,
        'linkUrl' => null,
    ]];

    // Earlier fakes would otherwise keep answering.
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed',
        'output' => [
            ['type' => 'message', 'content' => [[
                'type' => 'output_text',
                'text' => json_encode(['reply' => $reply, 'change_page' => $changePage, 'sections' => $sections, 'field_edits' => $fieldEdits], JSON_THROW_ON_ERROR),
            ]]],
        ],
    ])]);
}

/** Send a message about the page under test. */
function ask(string $message = 'Shorten the headline.', array $extra = []): AssistantMessage
{
    $id = test()->postJson(test()->url, [
        'message' => $message,
        'version' => test()->draft->refresh()->draft_version,
        'request_key' => (string) Str::uuid(),
        ...$extra,
    ])->assertOk()->json('message.id');

    return AssistantMessage::findOrFail($id);
}

function runTurn(AssistantMessage $turn): AssistantMessage
{
    (new GenerateAssistantReply($turn->id))->handle(app(AssistantResponder::class));

    return $turn->refresh();
}

it('queues one turn per request and offers the change to the editor without saving it', function () {
    $key = $this->getJson($this->url)->assertOk()
        ->assertJsonPath('available', true)
        ->assertJsonPath('messages', [])
        ->json('requestKey');
    $input = ['message' => 'Shorten the headline.', 'version' => 1, 'request_key' => $key, 'block_id' => 'hero-1'];

    $this->postJson($this->url, [...$input, 'version' => 2])->assertUnprocessable()->assertJsonValidationErrors('version');
    $id = $this->postJson($this->url, $input)->assertOk()->assertJsonPath('message.status', 'queued')->json('message.id');
    $this->postJson($this->url, $input)->assertOk()->assertJsonPath('message.id', $id);
    $this->postJson($this->url, [...$input, 'request_key' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonValidationErrors('message');
    Bus::assertDispatchedTimes(GenerateAssistantReply::class);

    $turn = AssistantMessage::findOrFail($id);
    fakeReply(reply: 'I shortened the headline.');
    runTurn($turn);
    runTurn($turn);
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) {
        $input = json_decode($request['input'], true);

        return $request['store'] === false
            && $request['text']['format']['name'] === 'arcane_assistant'
            && $request['text']['format']['strict'] === true
            && str_contains($request['instructions'], 'product guide')
            && $input['owner_message'] === 'Shorten the headline.'
            && $input['selected_block_id'] === 'hero-1'
            && $input['can_edit'] === true
            && sortKeys($input['saved_sections']) === sortKeys($this->draft->content['content']);
    });

    $this->getJson($this->url)->assertOk()
        ->assertJsonPath('messages.0.reply', 'I shortened the headline.')
        ->assertJsonPath('messages.0.change.base.content.0.props.heading', 'Learn ceramics with us')
        ->assertJsonPath('messages.0.change.result.content.0.props.heading', 'Learn ceramics');
    expect($this->draft->refresh()->draft_version)->toBe(1);
});

it('answers questions without offering a change and sends earlier turns as context', function () {
    $first = ask('How do I publish?');
    fakeReply([], [], 'Use Publish page at the top.', changePage: false);
    expect(runTurn($first)->document)->toBeNull()
        ->and($first->source_document)->toBeNull();

    // Sections returned alongside an answer are ignored.
    $second = ask('And then?');
    fakeReply(changePage: false, reply: 'Visitors can see it.');
    expect(runTurn($second)->document)->toBeNull();
    Http::assertSent(fn (Request $request) => (json_decode($request['input'], true)['conversation'][0]['owner'] ?? null) === 'How do I publish?');
    $this->getJson($this->url)->assertJsonPath('messages.0.change', null);
});

it('records what the editor applied and keeps the earlier page as a restore point', function () {
    $turn = ask();
    fakeReply();
    runTurn($turn);
    $changed = $turn->document;
    $update = route('assistant.update', [...$this->params, $turn]);
    $outcome = ['changes' => ['Updated Hero'], 'skipped' => [], 'undone' => false];

    // An ordinary autosave earlier in the session must not absorb the change.
    $manual = $this->draft->refresh()->content;
    $manual['content'][0]['props']['body'] = 'Evening classes.';
    $this->putJson(route('pages.draft', $this->params), ['document' => $manual, 'version' => 1, 'autosave' => true])->assertOk();
    $this->putJson(route('pages.draft', $this->params), ['document' => $changed, 'version' => 2, 'autosave' => true, 'restore_point' => true])->assertOk();
    $this->patchJson($update, $outcome)->assertOk()
        ->assertJsonPath('message.applied', true)
        ->assertJsonPath('message.change', null);
    $this->patchJson($update, [...$outcome, 'undone' => true])->assertOk()->assertJsonPath('message.outcome.undone', true);

    expect($turn->refresh()->document)->toBeNull()->and($turn->source_document)->toBeNull();
    $revision = $this->draft->revisions()->where('source', 'page_edit')->sole();
    expect($revision->document['content'][0]['props']['body'])->toBe('Evening classes.');

    $revisionParams = [...$this->params, $revision];
    $this->get(route('page-edits.revision', $revisionParams))->assertInertia(fn (Assert $view) => $view
        ->component('page-edits/revision'));
    $this->post(route('page-edits.restore', $revisionParams), ['version' => 1])->assertSessionHasErrors('version');
    $this->post(route('page-edits.restore', $revisionParams), ['version' => 3])
        ->assertRedirect(route('pages.edit', $this->params));
    expect($this->draft->refresh()->content['content'][0]['props']['heading'])->toBe('Learn ceramics with us');
});

it('keeps one conversation per website but offers changes only to the page asked about', function () {
    $turn = ask();
    fakeReply();
    runTurn($turn);
    $other = $this->site->pages()->create(['title' => 'Other', 'slug' => 'other', 'content' => $this->draft->content]);

    $this->getJson(route('assistant.index', [$this->site, $other]))->assertOk()
        ->assertJsonPath('messages.0.onThisPage', false)
        ->assertJsonPath('messages.0.pageTitle', $this->draft->title)
        ->assertJsonPath('messages.0.change', null);
});

it('fails invalid changes without saving and returns the allowance', function () {
    $turn = ask();
    fakeReply([[
        'type' => 'CallToAction',
        'existingId' => 'hero-1',
        'heading' => 'Learn ceramics',
        'body' => null,
        'linkLabel' => 'Sign up',
        'linkUrl' => 'http://example.com',
    ]]);

    expect(runTurn($turn)->status)->toBe(AssistantMessage::FAILED)
        ->and($turn->document)->toBeNull()
        ->and($turn->source_document)->toBeNull()
        ->and($this->draft->refresh()->draft_version)->toBe(1);
    $this->getJson($this->url)->assertJsonPath('messages.0.status', 'failed');

    config(['services.openai.key' => null]);
    $this->postJson($this->url, ['message' => 'Hi', 'version' => 1, 'request_key' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonValidationErrors('message');
});

it('treats a turn that lost its worker as failed and lets the owner carry on', function () {
    ask();
    $this->travel(AssistantMessage::STALE_MINUTES + 1)->minutes();

    $this->getJson($this->url)->assertJsonPath('messages.0.status', 'failed');
    ask('Try again.');
});

it('limits messages, and counts an edit only when the page changes, while Plus is sold', function () {
    config([
        'cashier.secret' => 'sk_test_fake',
        'cashier.webhook.secret' => 'whsec_fake',
        'billing.prices' => ['monthly' => 'price_month'],
        'billing.ai.free' => ['generation' => 1, 'edit' => 1, 'rewrite' => 1, 'message' => 3],
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
    ]);
    $left = fn (string $kind) => AiAllowance::for($this->site, $kind)['remaining'];

    $question = ask('How do I publish?');
    fakeReply([], [], 'Use Publish page.', changePage: false);
    runTurn($question);
    expect($left(AiAllowance::MESSAGE))->toBe(2)->and($left(AiAllowance::EDIT))->toBe(1);

    $edit = ask();
    fakeReply();
    runTurn($edit);
    expect($left(AiAllowance::MESSAGE))->toBe(1)->and($left(AiAllowance::EDIT))->toBe(0);

    // With no edits left the assistant still answers, and any change is discarded.
    $last = ask('Shorten it again.');
    fakeReply();
    expect(runTurn($last)->can_edit)->toBeFalse()->and($last->document)->toBeNull();
    $this->postJson($this->url, ['message' => 'More?', 'version' => 1, 'request_key' => (string) Str::uuid()])
        ->assertUnprocessable()->assertJsonValidationErrors('message');
});

it('scopes the conversation to its page and authenticated owner', function () {
    $turn = ask();
    $sibling = $this->site->pages()->create(['title' => 'Other', 'slug' => 'other', 'content' => $this->draft->content]);
    $otherSite = $this->owner->sites()->create(['name' => 'Other site']);
    $revision = $this->draft->revisions()->create(['version' => 1, 'document' => $this->draft->content]);
    $outcome = ['changes' => [], 'skipped' => [], 'undone' => false];

    $this->getJson(route('assistant.index', [$otherSite, $this->draft]))->assertNotFound();
    $this->patchJson(route('assistant.update', [$this->site, $sibling, $turn]), $outcome)->assertNotFound();
    $this->post(route('page-edits.restore', [$this->site, $sibling, $revision]), ['version' => 1])->assertNotFound();

    $this->actingAs(User::factory()->create());
    foreach ([
        ['GET', 'assistant.index', $this->params],
        ['POST', 'assistant.store', $this->params],
        ['PATCH', 'assistant.update', [...$this->params, $turn]],
        ['GET', 'page-edits.revision', [...$this->params, $revision]],
        ['POST', 'page-edits.restore', [...$this->params, $revision]],
    ] as [$method, $name, $params]) {
        $this->json($method, route($name, $params))->assertNotFound();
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
    $turn = ask();

    fakeReply([[
        'type' => 'ImageText',
        'existingId' => 'studio-info',
        'heading' => 'Learn ceramics',
        'body' => 'Local workshops.',
        'linkLabel' => null,
        'linkUrl' => null,
    ]]);
    runTurn($turn);

    Http::assertSent(function (Request $request) {
        $props = json_decode($request['input'], true)['saved_sections'][0]['props'];

        return ! array_key_exists('assetId', $props) && ! array_key_exists('alt', $props);
    });
    expect($turn->refresh()->status)->toBe(AssistantMessage::READY)
        ->and($turn->document['content'][0]['props']['assetId'])->toBe($image->id)
        ->and($turn->document['content'][0]['props']['alt'])->toBe('Pottery studio')
        ->and($turn->document['content'][0]['props']['heading'])->toBe('Learn ceramics');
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
    $turn = ask();

    fakeReply([
        ['type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'Preserve', 'existingId' => 'custom-layout', 'heading' => 'Columns', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'CallToAction', 'existingId' => 'book', 'heading' => 'Book a ceramics class', 'body' => null, 'linkLabel' => 'Book', 'linkUrl' => '/classes'],
    ], [['blockId' => 'opening', 'field' => 'heading', 'value' => 'Updated layout text']]);

    runTurn($turn);
    Http::assertSent(fn (Request $request) => ! array_key_exists('contentStyle', json_decode($request['input'], true)['saved_sections'][0]['props']));
    Http::assertSent(fn (Request $request) => json_decode($request['input'], true)['saved_sections'][1] === [
        'type' => 'Preserve',
        'props' => ['id' => 'custom-layout', 'heading' => 'Columns', 'body' => null, 'blockType' => 'Columns', 'layout' => 'right'],
    ]);
    Http::assertSent(fn (Request $request) => array_intersect_key(
        json_decode($request['input'], true)['saved_sections'][2]['props'],
        ['linkIcon' => true, 'ctaStyle' => true],
    ) === []);
    expect($turn->refresh()->status)->toBe(AssistantMessage::READY)
        ->and(sortKeys($turn->document['content'][0]['props']['presentation']))->toBe(sortKeys(['tone' => 'accent', 'anchor' => 'studio']))
        ->and(sortKeys($turn->document['content'][0]['props']['contentStyle']))->toBe(sortKeys(['headingSize' => 64, 'bodyColor' => '#ffffff']))
        ->and($turn->document['content'][1]['props']['left'][0]['props']['heading'])->toBe('Updated layout text')
        ->and($turn->document['content'][1]['props']['width'])->toBe('right')
        ->and($turn->document['content'][2]['props']['heading'])->toBe('Book a ceramics class')
        ->and($turn->document['content'][2]['props']['linkIcon'])->toBe('lucide:Calendar')
        ->and($turn->document['content'][2]['props']['ctaStyle'])->toBe(['buttonRadius' => 20, 'iconDirection' => 'row-reverse']);
});

it('preserves formatted bodies while allowing AI edits to their headings', function () {
    $html = '<p><strong>Formatted studio copy</strong></p>';
    $text = fn (string $id) => ['type' => 'Text', 'props' => ['id' => $id, 'heading' => 'Studio', 'body' => null, 'bodyHtml' => $html]];
    $this->draft->update(['content' => ['root' => [], 'content' => [
        $text('section'),
        ['type' => 'Columns', 'props' => ['id' => 'columns', 'width' => 'equal', 'left' => [$text('widget')], 'right' => []]],
    ]]]);
    $turn = ask();
    fakeReply([
        ['type' => 'Preserve', 'existingId' => 'section', 'heading' => 'Studio', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
        ['type' => 'Preserve', 'existingId' => 'columns', 'heading' => 'Columns', 'body' => null, 'linkLabel' => null, 'linkUrl' => null],
    ], [
        ['blockId' => 'section', 'field' => 'heading', 'value' => 'About the studio'],
        ['blockId' => 'widget', 'field' => 'heading', 'value' => 'Visit us'],
    ]);

    runTurn($turn);
    Http::assertSent(function (Request $request) {
        $input = json_decode($request['input'], true);

        return ! str_contains($request['input'], 'Formatted studio copy')
            && array_column($input['editable_fields'], 'field') === ['heading', 'heading'];
    });
    expect($turn->refresh()->status)->toBe(AssistantMessage::READY)
        ->and($turn->document['content'][0]['props']['heading'])->toBe('About the studio')
        ->and($turn->document['content'][0]['props']['bodyHtml'])->toBe($html)
        ->and($turn->document['content'][1]['props']['left'][0]['props']['heading'])->toBe('Visit us')
        ->and($turn->document['content'][1]['props']['left'][0]['props']['bodyHtml'])->toBe($html);
});

it('edits list copy without exposing or modifying image references and destinations', function () {
    $image = $this->site->images()->create(['name' => 'studio.webp', 'mime_type' => 'image/webp']);
    $block = ['type' => 'Services', 'props' => [
        'id' => 'services', 'heading' => 'Our services', 'body' => null,
        'items' => [['title' => 'Pottery', 'body' => 'Classes', 'price' => '$20', 'url' => '/classes', 'linkLabel' => 'Learn more', 'assetId' => $image->id, 'alt' => 'Studio']],
    ]];
    $this->draft->update(['content' => ['root' => [], 'content' => [$block]]]);
    $turn = ask();
    fakeReply([['type' => 'Preserve', 'existingId' => 'services', 'heading' => 'Services', 'body' => null, 'linkLabel' => null, 'linkUrl' => null]], [
        ['blockId' => 'services', 'field' => 'items.0.title', 'value' => 'Ceramics'],
    ]);
    runTurn($turn);
    Http::assertSent(function (Request $request) use ($image) {
        $input = json_decode($request['input'], true);

        return ! str_contains($request['input'], $image->id)
            && ! str_contains($request['input'], '/classes')
            && collect($input['editable_fields'])->contains(fn ($field) => $field['field'] === 'items.0.title' && $field['value'] === 'Pottery');
    });
    $item = $turn->refresh()->document['content'][0]['props']['items'][0];
    expect($turn->status)->toBe(AssistantMessage::READY)
        ->and($item['title'])->toBe('Ceramics')
        ->and($item['assetId'])->toBe($image->id)
        ->and($item['url'])->toBe('/classes')
        ->and($item['alt'])->toBe('Studio');
});

it('rejects attempts to edit protected fields', function () {
    $this->draft->update(['content' => ['root' => [], 'content' => [[
        'type' => 'ClickToCall', 'props' => ['id' => 'call', 'label' => 'Call us', 'phone' => '555-123-4567'],
    ]]]]);
    $turn = ask();
    fakeReply([['type' => 'Preserve', 'existingId' => 'call', 'heading' => 'ClickToCall', 'body' => null, 'linkLabel' => null, 'linkUrl' => null]], [
        ['blockId' => 'call', 'field' => 'phone', 'value' => '555-999-9999'],
    ]);
    runTurn($turn);
    expect($turn->refresh()->status)->toBe(AssistantMessage::FAILED)
        ->and($turn->document)->toBeNull();
});

function section(string $type, array $values = []): array
{
    return [...['type' => $type, 'existingId' => null, 'heading' => $type, 'body' => null, 'linkLabel' => null, 'linkUrl' => null, 'layout' => null, 'items' => []], ...$values];
}

it('adds every kind of block without inventing pictures or contact details', function () {
    $turn = ask('Add one of everything.');
    $item = ['title' => 'First', 'text' => 'Details', 'detail' => 'Owner', 'price' => '$20', 'url' => '/classes'];
    $sections = [section('Hero', ['existingId' => 'hero-1'])];
    foreach (AssistantBlocks::TYPES as $type) {
        $sections[] = section($type, [
            'items' => in_array($type, ['Services', 'Pricing', 'Faq', 'Testimonials', 'Team', 'ButtonGroup', 'SocialLinks', 'Columns'], true) ? [$item, $item] : [],
            'linkLabel' => $type === 'CallToAction' ? 'Book' : null,
            'linkUrl' => $type === 'CallToAction' ? '/classes' : null,
        ]);
    }
    fakeReply($sections);

    expect(runTurn($turn)->status)->toBe(AssistantMessage::READY);
    $blocks = collect($turn->document['content'])->skip(1)->keyBy('type');
    expect($blocks->keys()->all())->toEqualCanonicalizing(AssistantBlocks::TYPES)
        ->and($blocks['Team']['props']['items'][0])->toMatchArray(['name' => 'First', 'role' => 'Owner', 'assetId' => null])
        ->and($blocks['BusinessInfo']['props']['phone'])->toBeNull()
        ->and($blocks['ClickToCall']['props']['phone'])->toBeNull()
        ->and($blocks['Columns']['props']['right'][0]['props']['heading'])->toBe('First')
        ->and($blocks['ContactForm']['props']['confirmation'])->toBeFalse();
});

it('changes layouts, including on blocks managed in the editor', function () {
    $this->draft->update(['content' => ['root' => [], 'content' => [
        ['type' => 'Hero', 'props' => ['id' => 'hero-1', 'heading' => 'Learn ceramics', 'body' => null]],
        ['type' => 'Services', 'props' => ['id' => 'services', 'heading' => 'Services', 'body' => null, 'items' => []]],
        ['type' => 'Columns', 'props' => ['id' => 'columns', 'width' => 'equal', 'left' => [], 'right' => []]],
    ]]]);
    $turn = ask('Change the layouts.');
    fakeReply([
        section('Hero', ['existingId' => 'hero-1', 'heading' => 'Learn ceramics', 'layout' => 'image']),
        section('Preserve', ['existingId' => 'services', 'layout' => 'rows']),
        section('Preserve', ['existingId' => 'columns', 'layout' => 'left']),
    ]);
    runTurn($turn);

    expect($turn->document['content'][0]['props']['layout'])->toBe('image')
        ->and($turn->document['content'][1]['props']['layout'])->toBe('rows')
        ->and($turn->document['content'][2]['props']['width'])->toBe('left');
});

it('rejects a layout the block does not have and a change of block kind', function () {
    $turn = ask();
    fakeReply([section('Hero', ['existingId' => 'hero-1', 'layout' => 'rows'])]);
    expect(runTurn($turn)->status)->toBe(AssistantMessage::FAILED);

    $turn = ask();
    fakeReply([section('Faq', ['existingId' => 'hero-1'])]);
    expect(runTurn($turn)->status)->toBe(AssistantMessage::FAILED);
});

it('adds a stock photo to an empty picture and tells the editor about it', function () {
    Storage::fake('site-media');
    config(['services.pexels.key' => 'test-key']);
    fakeReply([[
        'type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics with us', 'body' => 'Local workshops.',
        'linkLabel' => null, 'linkUrl' => null, 'layout' => 'split', 'imageQuery' => 'pottery wheel',
    ]]);
    fakePexels();

    $message = ask('Add a photo to the top.');
    app()->call([new GenerateAssistantReply($message->id), 'handle']);

    $image = $this->site->images()->sole();
    expect($message->refresh()->document['content'][0]['props'])
        ->toMatchArray(['assetId' => $image->id, 'alt' => 'A wheel', 'layout' => 'split']);
    $this->getJson($this->url)->assertJsonPath('messages.0.change.images.0.id', $image->id);
});

it('leaves the page alone and says so when a lone photo cannot be fetched', function () {
    config(['services.pexels.key' => 'test-key']);
    fakeReply([[
        'type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics with us', 'body' => 'Local workshops.',
        'linkLabel' => null, 'linkUrl' => null, 'layout' => 'split', 'imageQuery' => 'pottery wheel',
    ]]);
    Http::fake(['api.pexels.com/*' => Http::response([], 500)]);

    $message = ask('Add a photo to the top.');
    app()->call([new GenerateAssistantReply($message->id), 'handle']);

    expect($message->refresh()->status)->toBe(AssistantMessage::READY)
        ->and($message->document)->toBeNull()
        ->and($message->reply)->toContain('stock photo');
});

it('never replaces a picture that is already there', function () {
    config(['services.pexels.key' => 'test-key']);
    $image = $this->site->images()->create(['name' => 'Mine', 'mime_type' => 'image/jpeg']);
    $this->draft->update(['content' => ['root' => [], 'content' => [
        ['type' => 'Hero', 'props' => ['id' => 'hero-1', 'heading' => 'Learn ceramics with us', 'body' => 'Local workshops.', 'layout' => 'split', 'assetId' => $image->id, 'alt' => 'Mine']],
    ]]]);
    fakeReply([[
        'type' => 'Hero', 'existingId' => 'hero-1', 'heading' => 'Learn ceramics', 'body' => 'Local workshops.',
        'linkLabel' => null, 'linkUrl' => null, 'imageQuery' => 'pottery wheel',
    ]]);

    $message = ask('Use a different photo.');
    app()->call([new GenerateAssistantReply($message->id), 'handle']);

    expect($message->refresh()->document['content'][0]['props']['assetId'])->toBe($image->id);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'pexels'));
});

function fakePexels(): void
{
    $picture = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($picture);
    $jpeg = (string) ob_get_clean();

    Http::fake([
        'api.pexels.com/v1/search*' => Http::response(['photos' => [
            ['id' => 7, 'alt' => 'A wheel', 'src' => ['medium' => 'https://images.pexels.com/photos/7/m.jpeg']],
        ]]),
        'api.pexels.com/v1/photos/7' => Http::response(['photographer' => 'Ada', 'src' => ['large' => 'https://images.pexels.com/photos/7/l.jpeg']]),
        'images.pexels.com/*' => Http::response($jpeg),
    ]);
}
