<?php

use App\Jobs\GeneratePage;
use App\Models\PageGeneration;
use App\Models\User;
use App\SiteDesign\SampleImages;
use App\SiteGeneration\GeneratedPage;
use App\SiteGeneration\OpenAiPageGenerator;
use App\SiteGeneration\PageGenerator;
use App\SiteGeneration\WebsiteBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.openai.key' => 'fake-test-key']);
    Bus::fake([GeneratePage::class]);
    $this->owner = User::factory()->create();
    $this->site = $this->owner->sites()->create([
        'name' => 'Studio North',
        'website_brief' => 'Studio North offers ceramics workshops and private lessons.',
    ]);
});

function pageFixture(): array
{
    return ['sections' => [
        ['type' => 'Hero', 'heading' => 'Learn ceramics', 'body' => 'Group classes and private lessons.'],
        ['type' => 'Text', 'heading' => 'What to expect', 'body' => 'Small groups.'],
    ]];
}

function pageInput(array $overrides = []): array
{
    return [...['title' => 'Workshops', 'slug' => 'workshops', 'request_key' => (string) Str::uuid()], ...$overrides];
}

function runGeneration(PageGeneration $generation, array|Throwable $result): void
{
    $generator = Mockery::mock(PageGenerator::class);
    $expectation = $generator->shouldReceive('generate')->once();
    $result instanceof Throwable ? $expectation->andThrow($result) : $expectation->andReturn($result);
    $job = new GeneratePage($generation->id);
    $job->handle($generator);
    // A repeated delivery finds the request already claimed.
    $job->handle($generator);
}

it('queues one page and returns the original request for a repeated key', function () {
    $input = pageInput(['instruction' => '  Focus on beginners.  ']);

    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), $input)
        ->assertRedirect(route('page-generations.show', [$this->site, $this->site->pageGenerations()->sole()]));
    $this->post(route('page-generations.store', $this->site), $input)->assertRedirect();

    $generation = $this->site->pageGenerations()->sole();
    expect($generation->only('title', 'slug', 'instruction', 'status'))->toBe([
        'title' => 'Workshops', 'slug' => 'workshops', 'instruction' => 'Focus on beginners.', 'status' => PageGeneration::QUEUED,
    ]);
    Bus::assertDispatchedTimes(GeneratePage::class, 1);
    expect($this->site->pages()->count())->toBe(0);
});

it('validates the title, a free URL path, and the request key', function () {
    $this->actingAs($this->owner);
    $this->site->pages()->create(['title' => 'About', 'slug' => 'about', 'content' => ['root' => [], 'content' => []]]);
    $url = route('page-generations.store', $this->site);

    $this->post($url, pageInput(['title' => '']))->assertSessionHasErrors('title');
    $this->post($url, pageInput(['slug' => 'Not A Slug']))->assertSessionHasErrors('slug');
    $this->post($url, pageInput(['slug' => 'about']))->assertSessionHasErrors('slug');
    $this->post($url, pageInput(['request_key' => 'nope']))->assertSessionHasErrors('request_key');
    $this->post($url, pageInput(['instruction' => str_repeat('a', 1001)]))->assertSessionHasErrors('instruction');

    expect($this->site->pageGenerations()->exists())->toBeFalse();
    Bus::assertNothingDispatched();
});

it('needs a configured provider and a saved brief', function () {
    $this->actingAs($this->owner);
    $url = route('page-generations.store', $this->site);

    config(['services.openai.key' => null]);
    $this->post($url, pageInput())->assertSessionHasErrors('generation');

    config(['services.openai.key' => 'fake-test-key']);
    $this->site->update(['website_brief' => null]);
    $this->post($url, pageInput())->assertSessionHasErrors('generation');

    expect($this->site->pageGenerations()->exists())->toBeFalse();
    Bus::assertNothingDispatched();
});

it('offers the add page dialog what it needs to explain generation', function () {
    $this->actingAs($this->owner)->get(route('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->component('sites/show')
        ->where('generation.available', true)
        ->where('generation.hasBrief', true)
        ->where('generation.suspended', false)
        ->where('generation.allowance', null)
        ->has('generation.requestKey'));

    config(['services.openai.key' => null]);
    $this->site->update(['website_brief' => null]);
    $this->get(route('sites.show', $this->site))->assertInertia(fn (Assert $view) => $view
        ->where('generation.available', false)->where('generation.hasBrief', false));
});

it('saves the generated page as a private draft and opens it in the editor', function () {
    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), pageInput());
    $generation = $this->site->pageGenerations()->sole();

    $this->get(route('page-generations.show', [$this->site, $generation]))->assertInertia(fn (Assert $view) => $view
        ->component('page-generations/show')->where('generation.status', PageGeneration::QUEUED));

    runGeneration($generation, pageFixture());

    $page = $this->site->pages()->sole();
    expect($generation->refresh()->status)->toBe(PageGeneration::READY)
        ->and($generation->page_id)->toBe($page->id)
        ->and($page->only('title', 'slug', 'draft_version'))->toBe(['title' => 'Workshops', 'slug' => 'workshops', 'draft_version' => 1])
        ->and($page->content['content'][0]['type'])->toBe('Hero')
        ->and($this->site->live_publication_id)->toBeNull();

    $this->get(route('page-generations.show', [$this->site, $generation]))
        ->assertRedirect(route('pages.edit', [$this->site, $page]));
});

it('fails without touching the website when the output is unusable or the path was taken', function (array|Throwable $result) {
    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), pageInput());
    $generation = $this->site->pageGenerations()->sole();

    runGeneration($generation, $result);

    expect($generation->refresh()->status)->toBe(PageGeneration::FAILED)
        ->and($generation->page_id)->toBeNull()
        ->and($this->site->pages()->count())->toBe(0);
    $this->get(route('page-generations.show', [$this->site, $generation]))->assertInertia(fn (Assert $view) => $view
        ->where('generation.status', PageGeneration::FAILED));
})->with([
    'unknown block' => [['sections' => [['type' => 'Script', 'heading' => 'x', 'body' => null]]]],
    'no sections' => [['sections' => []]],
    'provider error' => [new RuntimeException('Provider failed.')],
]);

it('never overwrites a page that took the path while the request was queued', function () {
    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), pageInput());
    $generation = $this->site->pageGenerations()->sole();
    $mine = $this->site->pages()->create(['title' => 'Mine', 'slug' => 'workshops', 'content' => ['root' => [], 'content' => []]]);

    runGeneration($generation, pageFixture());

    expect($generation->refresh()->status)->toBe(PageGeneration::FAILED)
        ->and($this->site->pages()->sole()->is($mine))->toBeTrue()
        ->and($mine->refresh()->title)->toBe('Mine');
});

it('keeps generations private and scoped to their own website', function () {
    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), pageInput());
    $generation = $this->site->pageGenerations()->sole();
    $sibling = $this->owner->sites()->create(['name' => 'Sibling']);

    $this->get(route('page-generations.show', [$sibling, $generation]))->assertNotFound();

    $this->actingAs(User::factory()->create());
    $this->get(route('page-generations.show', [$this->site, $generation]))->assertNotFound();
    $this->post(route('page-generations.store', $this->site), pageInput())->assertNotFound();
    expect($this->site->pageGenerations()->count())->toBe(1);
});

it('sends a strict schema to OpenAI with the page, notes, and other pages', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(fakeProviderPage(pageFixture()))]);
    config(['services.openai.site_critique' => false]);

    $result = app(OpenAiPageGenerator::class)->generate(
        'Studio North', 'Ceramics workshops.', 'Workshops', 'workshops', 'Focus on beginners.',
        [['title' => 'Home', 'slug' => 'home']],
    );

    expect($result)->toBe(pageFixture());
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer fake-test-key')
        && $request['store'] === false
        && $request['text']['format']['name'] === 'arcane_page_generation'
        && $request['text']['format']['strict'] === true
        && $request['text']['format']['schema']['additionalProperties'] === false
        && json_decode($request['input'], true) === [
            'website_name' => 'Studio North',
            'business_brief' => 'Ceramics workshops.',
            'page' => ['title' => 'Workshops', 'slug' => 'workshops', 'is_home' => false],
            'owner_notes_for_this_page' => 'Focus on beginners.',
            'other_pages' => [['title' => 'Home', 'slug' => 'home']],
        ]);
});

function fakeProviderPage(array $page): array
{
    return [
        'status' => 'completed',
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($page)]]]],
    ];
}

it('drafts at the configured effort and then has an editor revise the draft', function () {
    $revised = pageFixture();
    $revised['sections'][0]['heading'] = 'Meet the studio';
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
        ->push(fakeProviderPage(pageFixture()))
        ->push(fakeProviderPage($revised))]);

    $result = app(OpenAiPageGenerator::class)->generate('Studio North', 'Ceramics workshops.', 'Workshops', 'workshops', null, []);

    expect($result['sections'][0]['heading'])->toBe('Meet the studio');
    $sent = Http::recorded()->map(fn ($pair) => $pair[0])->values();
    expect($sent)->toHaveCount(2)
        ->and($sent[0]['reasoning']['effort'])->toBe('medium')
        ->and($sent[0]['text']['format']['name'])->toBe('arcane_page_generation')
        ->and($sent[1]['reasoning']['effort'])->toBe('low')
        ->and($sent[1]['text']['format']['name'])->toBe('arcane_page_critique')
        ->and(json_decode($sent[1]['input'], true)['draft'])->toBe(pageFixture());
});

it('keeps the draft when the editor pass fails or returns an unusable page', function (array $second) {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
        ->push(fakeProviderPage(pageFixture()))
        ->push($second)]);

    expect(app(OpenAiPageGenerator::class)->generate('Studio North', 'Ceramics workshops.', 'Workshops', 'workshops', null, []))
        ->toBe(pageFixture());
})->with([
    'provider error' => [['status' => 'failed']],
    'no sections' => [fakeProviderPage(['sections' => []])],
]);

it('can skip the editor pass and reasoning effort is configurable', function () {
    config(['services.openai.site_critique' => false, 'services.openai.site_effort' => 'high']);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(fakeProviderPage(pageFixture()))]);

    app(OpenAiPageGenerator::class)->generate('Studio North', 'Ceramics workshops.', 'Workshops', 'workshops', null, []);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['reasoning']['effort'] === 'high');
});

it('offers the generator the layouts, hero buttons, and image styles the editor supports', function () {
    $schema = (fn () => $this->schema())->call(app(OpenAiPageGenerator::class));
    $section = $schema['properties']['sections']['items']['properties'];

    expect($section['type']['enum'])->toContain('ImageText', 'ButtonGroup', 'SocialLinks')
        ->and($section['image']['enum'])->toBe([...array_keys(SampleImages::STYLES), null])
        ->and(array_diff(array_merge(...array_values(GeneratedPage::LAYOUTS)), $section['layout']['enum']))->toBe([]);
});

it('adds editable empty profiles for a sparse link in bio request', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(fakeProviderPage(pageFixture()))]);
    config(['services.openai.site_critique' => false]);

    $result = app(OpenAiPageGenerator::class)->generate('Alex', 'An illustrator.', 'Links', 'links', 'Link in bio style page', []);
    $content = GeneratedPage::document($result, ['links'])['content'];

    expect($content[2]['type'])->toBe('SocialLinks')
        ->and($content[2]['props']['items'][0])->toBe(['label' => 'Instagram', 'url' => null])
        ->and($content[2]['props']['items'])->toHaveCount(5);

    $withoutSocial = app(OpenAiPageGenerator::class)->generate('Alex', 'An illustrator.', 'Links', 'links', 'Link in bio without social links', []);
    expect($withoutSocial['sections'])->toHaveCount(2);
});

it('creates editable stacked link blocks and leaves missing social URLs blank', function () {
    $content = GeneratedPage::document(['sections' => [
        ['type' => 'ButtonGroup', 'items' => [
            ['title' => 'Workshops', 'body' => '/workshops'],
            ['title' => 'Invalid', 'body' => '/missing'],
        ]],
        ['type' => 'SocialLinks', 'items' => [
            ['title' => 'Instagram', 'body' => 'https://instagram.com/studionorth'],
            ['title' => 'YouTube', 'body' => ''],
            ['title' => 'Unsafe', 'body' => 'javascript:alert(1)'],
        ]],
    ]], ['workshops'])['content'];

    expect($content[0]['props']['items'])->toBe([['label' => 'Workshops', 'url' => '/workshops']])
        ->and($content[0]['props']['contentStyle']['buttonGroupLayout'])->toBe('column')
        ->and($content[0]['props']['contentStyle']['buttonWidth'])->toBe('100%')
        ->and($content[1]['props']['buttonLayout'])->toBe('stack')
        ->and($content[1]['props']['items'])->toBe([
            ['label' => 'Instagram', 'url' => 'https://instagram.com/studionorth'],
            ['label' => 'YouTube', 'url' => null],
            ['label' => 'Unsafe', 'url' => null],
        ]);
});

it('turns generated service and FAQ items into editable validated blocks', function () {
    $output = ['sections' => [
        ['type' => 'Services', 'heading' => 'Our services', 'body' => 'Explore our work.', 'linkLabel' => null, 'linkUrl' => null,
            'items' => [['title' => 'Roofing', 'body' => 'Discuss your roofing needs.']]],
        ['type' => 'Faq', 'heading' => 'Common questions', 'body' => null, 'linkLabel' => null, 'linkUrl' => null,
            'items' => [['title' => 'What should I ask?', 'body' => 'Ask about the scope of the work.']]],
        ['type' => 'ContactForm', 'heading' => 'Get in touch', 'body' => 'Tell us about your project.', 'linkLabel' => null, 'linkUrl' => null, 'items' => []],
    ]];

    $content = GeneratedPage::document($output, ['home'])['content'];

    expect($content[0]['props']['items'][0]['title'])->toBe('Roofing')
        ->and($content[1]['props']['items'][0])->toBe(['question' => 'What should I ask?', 'answer' => 'Ask about the scope of the work.'])
        ->and($content[2]['type'])->toBe('ContactForm');
});

it('turns generated layouts, hero buttons, and image choices into validated blocks', function () {
    Storage::fake('site-media');
    $output = ['sections' => [
        ['type' => 'Hero', 'heading' => 'Studio North', 'body' => 'Ceramics.', 'eyebrow' => 'Ceramics workshops', 'layout' => 'split', 'image' => 'waves',
            'linkLabel' => 'See workshops', 'linkUrl' => '/workshops', 'secondaryLabel' => 'Elsewhere', 'secondaryUrl' => '/nowhere'],
        ['type' => 'Services', 'heading' => 'What we offer', 'layout' => 'icons', 'items' => [['title' => 'Classes', 'body' => 'Group classes.']]],
        ['type' => 'Text', 'heading' => 'Hello', 'body' => 'Welcome.', 'layout' => 'columns'],
        ['type' => 'ImageText', 'heading' => 'The studio', 'body' => 'Our space.', 'image' => 'dunes'],
    ]];

    [$hero, $services, $text, $imageText] = GeneratedPage::document($output, ['home', 'workshops'], $this->site)['content'];

    expect($hero['props'])->toMatchArray(['layout' => 'split', 'eyebrow' => 'Ceramics workshops', 'linkUrl' => '/workshops'])
        ->and($hero['props'])->not->toHaveKeys(['secondaryLabel', 'secondaryUrl'])
        ->and($this->site->images()->whereKey($hero['props']['assetId'])->exists())->toBeTrue()
        ->and($imageText['props']['assetId'])->not->toBe($hero['props']['assetId'])
        ->and($services['props']['layout'])->toBe('icons')
        ->and($text['props']['layout'])->toBe('columns');

    // Unknown styles leave the slot empty, a split Hero without a picture is centred, and a layout from another block is dropped.
    [$inner, $innerText] = GeneratedPage::document(['sections' => [
        ['type' => 'Hero', 'heading' => 'Workshops', 'body' => null, 'layout' => 'split', 'image' => 'not-a-style'],
        ['type' => 'Text', 'heading' => 'Learn', 'body' => 'Classes.', 'layout' => 'cards'],
    ]], ['workshops'], $this->site)['content'];
    expect($inner['props']['layout'])->toBe('centered')
        ->and($inner['props'])->not->toHaveKey('assetId')
        ->and($innerText['props'])->not->toHaveKey('layout');
});

it('leaves image slots empty when there is no website to hold the art', function () {
    $output = ['sections' => [['type' => 'Hero', 'heading' => 'Hi', 'body' => null, 'layout' => 'image', 'image' => 'waves']]];

    expect(GeneratedPage::document($output, ['home'])['content'][0]['props'])->not->toHaveKey('assetId');
});

it('puts the richer brief details in the saved brief', function () {
    $site = $this->owner->sites()->create(['name' => 'Summit Plumbing']);

    $this->actingAs($this->owner)->put(route('sites.update', $site), ['name' => 'Summit Plumbing', 'website_details' => [
        'kind' => 'Business',
        'description' => 'A family plumbing firm serving the valley.',
        'location' => 'Eagle Valley',
        'offerings' => "Boiler servicing\nEmergency leak repair",
        'differentiators' => 'Family run since 1998.',
    ]])->assertSessionHasNoErrors();

    $brief = $site->fresh()->website_brief;
    expect($brief)->toContain('Location or area served: Eagle Valley')
        ->and($brief)->toContain("Services or products: Boiler servicing\nEmergency leak repair")
        ->and($brief)->toContain('What sets it apart: Family run since 1998.');
    expect(WebsiteBrief::import($brief))->toMatchArray(['location' => 'Eagle Valley', 'differentiators' => 'Family run since 1998.']);
});

it('saves a business description given with the request when none exists yet', function () {
    $this->site->update(['website_brief' => null]);

    $this->actingAs($this->owner)->post(route('page-generations.store', $this->site), pageInput([
        'description' => 'Ceramics workshops and private lessons.',
    ]))->assertSessionHasNoErrors();

    expect($this->site->refresh()->website_brief)->toContain('Ceramics workshops')
        ->and($this->site->pageGenerations()->count())->toBe(1);
});
