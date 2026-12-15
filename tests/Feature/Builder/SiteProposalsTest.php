<?php

use App\Jobs\GenerateSiteProposal;
use App\Models\Site;
use App\Models\SiteProposal;
use App\Models\User;
use App\SiteDesign\SampleImages;
use App\SiteGeneration\OpenAiSiteGenerator;
use App\SiteGeneration\ProposalPages;
use App\SiteGeneration\SiteGenerator;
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
    Bus::fake([GenerateSiteProposal::class]);
});

function proposalFixture(): array
{
    $output = ['pages' => [
        [
            'title' => 'Welcome to Studio North',
            'slug' => 'home',
            'sections' => [['type' => 'Hero', 'heading' => 'Meet Studio North', 'body' => 'Local ceramic workshops.']],
        ],
        [
            'title' => 'Workshops',
            'slug' => 'workshops',
            'sections' => [['type' => 'Text', 'heading' => 'Learn ceramics', 'body' => 'Group classes and private lessons.']],
        ],
    ]];

    return $output;
}

function proposalInput(): array
{
    return ['pages' => ['Workshops'], 'request_key' => (string) Str::uuid()];
}

it('requires a saved brief and snapshots it with only the selected pages', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Alex']);
    $sibling = $owner->sites()->create(['name' => 'A different website']);
    $endpoint = route('proposals.store', $site);
    $input = proposalInput();

    $this->actingAs($owner)->post($endpoint, [...$input, 'brief' => 'This request cannot supply its own brief.'])
        ->assertSessionHasErrors('website_brief');
    Bus::assertNothingDispatched();

    $description = 'A portfolio of my nature photography for local collectors.';
    $details = [
        'kind' => 'Personal',
        'description' => $description,
        'goal' => 'Sell prints',
        'audience' => 'Local collectors',
        'tone' => 'Professional',
        'appearance' => 'Natural colors',
    ];
    $brief = "Website type: Personal\nName: Alex\nAbout: {$description}\nGoal: Sell prints\nAudience: Local collectors\nTone: Professional\nStyle and additional notes: Natural colors";
    $settings = route('sites.update', $site);
    $this->put($settings, ['name' => 'Alex', 'website_details' => ['description' => 'Too short']])
        ->assertSessionHasErrors('website_details.description');
    $this->put($settings, ['name' => 'Alex', 'website_details' => ['kind' => 'Personal']])
        ->assertRedirect(route('sites.settings', $site));
    expect($site->refresh()->website_brief)->toBeNull();
    $this->put($settings, ['name' => 'Alex', 'website_details' => [...$details, 'pages' => ['Projects']]])
        ->assertSessionHasErrors('website_details');
    $this->put($settings, ['name' => 'Alex', 'website_details' => $details])
        ->assertRedirect(route('sites.settings', $site));
    $site->update(['website_details' => $details + ['pages' => ['Projects'], 'public_name' => 'Retired alias']]);
    $this->get(route('sites.settings', $site))->assertInertia(fn (Assert $view) => $view
        ->where('site.website_details', $details)
        ->where('site.website_brief', $brief));
    $this->get(route('proposals.index', $site))->assertInertia(fn (Assert $view) => $view
        ->where('site.website_brief', $brief)
        ->missing('defaultPages'));
    $this->get(route('proposals.index', $sibling))->assertInertia(fn (Assert $view) => $view
        ->where('site.website_brief', null));

    foreach ([[], ['About', 'about'], ['Home'], ['About, Projects'], ['A', 'B', 'C', 'D', 'E']] as $pages) {
        $this->postJson($endpoint, [...$input, 'pages' => $pages])->assertUnprocessable();
    }
    $this->post($endpoint, [...$input, 'pages' => ['Gallery', 'About']])->assertRedirect();
    $proposal = $site->proposals()->sole();

    $this->put($settings, ['name' => 'Alex', 'website_details' => array_replace($details, ['description' => 'A new brief used by future generations only.'])])
        ->assertRedirect(route('sites.settings', $site));
    expect($site->refresh()->website_details)->not->toHaveKey('pages');
    expect($proposal->refresh()->brief)->toBe($brief."\n\nRequested pages: Home, Gallery, About");
    $this->put($settings, ['name' => 'Alex Photography'])->assertRedirect(route('sites.settings', $site));
    expect($site->refresh()->website_brief)->toContain("Name: Alex Photography\n");
    $this->post($endpoint, $input)->assertRedirect(route('proposals.show', [$site, $proposal]));
    Bus::assertDispatchedTimes(GenerateSiteProposal::class);
});

function makeProposal(Site $site): SiteProposal
{
    $site->update(['website_brief' => 'Studio North offers ceramics workshops and private lessons.']);
    test()->post(route('proposals.store', $site), proposalInput())->assertRedirect();
    $proposal = $site->proposals()->sole();

    return $proposal;
}

function runProposalJob(SiteProposal $proposal, array $fixture): void
{
    $generator = Mockery::mock(SiteGenerator::class);
    $generator->shouldReceive('generate')->once()->andReturn($fixture);
    $job = new GenerateSiteProposal($proposal->id);
    $job->handle($generator);
    $job->handle($generator);
}

it('creates new page drafts once and requires approval before updating existing pages', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $home = $site->pages()->sole();
    $site->update(['website_brief' => 'Studio North offers ceramics workshops and private lessons.']);
    $input = proposalInput();

    $this->get(route('proposals.index', $site))->assertInertia(fn (Assert $view) => $view
        ->component('proposals/index')->where('generationAvailable', true));
    $this->post(route('proposals.store', $site), $input)->assertRedirect();
    $proposal = $site->proposals()->sole();
    $params = [$site, $proposal];
    $this->post(route('proposals.store', $site), $input)->assertRedirect(route('proposals.show', $params));

    Bus::assertDispatchedTimes(GenerateSiteProposal::class);
    expect($proposal->status)->toBe(SiteProposal::QUEUED);
    $this->post(route('proposals.apply', $params), ['version' => 1])->assertSessionHasErrors('version');
    $this->travel(3)->minutes();
    $this->get(route('proposals.show', $params))->assertInertia(fn (Assert $view) => $view
        ->where('proposal.queueDelayed', true));

    runProposalJob($proposal, proposalFixture());
    $workshops = $site->pages()->where('slug', 'workshops')->sole();

    $this->get(route('proposals.show', $params))->assertInertia(fn (Assert $view) => $view
        ->component('proposals/show')
        ->where('proposal.status', SiteProposal::READY)
        ->where('pages.0.replaces', 'Home')
        ->where('pages.1.saved', true)
        ->where('pages.1.savedPageId', $workshops->id));

    $this->get(route('proposals.edit', [$site, $proposal, 0]))->assertInertia(fn (Assert $view) => $view
        ->component('builder/proposal-edit')
        ->has('pages', 1)
        ->where('pages.0.slug', 'home')
        ->where('document.content.0.props.heading', 'Meet Studio North'));

    $this->get(route('proposals.edit', [$site, $proposal, 1]))->assertNotFound();
    $this->get(route('sites.show', $site))->assertInertia(fn (Assert $view) => $view
        ->where('pages.data.1.slug', 'workshops'));
    $this->get(route('pages.edit', [$site, $workshops]))->assertOk();

    expect($home->refresh()->title)->toBe('Home')
        ->and($site->pages()->count())->toBe(2)
        ->and($workshops->content['content'][0]['props']['heading'])->toBe('Learn ceramics');
    $workshops->update(['title' => 'My edited Workshops']);

    $proposal->refresh();
    $document = $proposal->pages[0]['document'];
    $document['content'][0]['props']['heading'] = 'Review approved this heading';
    $endpoint = route('proposals.draft', [$site, $proposal, 0]);

    $this->putJson($endpoint, ['version' => 1, 'document' => $document])
        ->assertOk()->assertJsonPath('version', 2);
    $this->putJson($endpoint, ['version' => 1, 'document' => $document])->assertConflict();
    $this->post(route('proposals.apply', $params), ['version' => 1])->assertSessionHasErrors('version');
    expect($site->pages()->count())->toBe(2);

    $this->post(route('proposals.apply', $params), ['version' => 2])->assertRedirect(route('proposals.show', $params));
    $this->post(route('proposals.apply', $params), ['version' => 2])->assertRedirect(route('proposals.show', $params));
    expect($home->refresh()->content['content'][0]['props']['heading'])->toBe('Review approved this heading')
        ->and($home->draft_version)->toBe(2)
        ->and($home->revisions()->sole()->source)->toBe('site_proposal')
        ->and($workshops->refresh()->title)->toBe('My edited Workshops')
        ->and($proposal->refresh()->status)->toBe(SiteProposal::APPLIED);
    $this->putJson($endpoint, ['version' => 2, 'document' => $document])->assertConflict();
});

it('preserves a draft created after the generation request and rejects its stale replacement', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $proposal = makeProposal($site);
    $this->post(route('pages.store', $site), ['title' => 'Manual workshops', 'slug' => 'workshops'])->assertRedirect();
    runProposalJob($proposal, proposalFixture());

    $this->post(route('proposals.apply', [$site, $proposal]), ['version' => 1])->assertSessionHasErrors('version');

    expect($site->pages()->where('slug', 'home')->sole()->title)->toBe('Home')
        ->and($site->pages()->where('slug', 'workshops')->sole()->title)->toBe('Manual workshops')
        ->and($proposal->refresh()->status)->toBe(SiteProposal::READY);
});

it('preserves manual draft edits after generation and rejects invalid provider output', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $home = $site->pages()->sole();
    $proposal = makeProposal($site);
    runProposalJob($proposal, proposalFixture());

    $manual = $home->content;
    $manual['content'][0]['props']['heading'] = 'Keep my manual edit';
    $this->putJson(route('pages.draft', [$site, $home]), ['version' => 1, 'document' => $manual])->assertOk();
    $this->post(route('proposals.apply', [$site, $proposal]), ['version' => 1])->assertSessionHasErrors('version');

    $this->post(route('proposals.store', $site), proposalInput())->assertRedirect();
    $invalid = $site->proposals()->latest('id')->firstOrFail();
    $fixture = proposalFixture();
    $fixture['pages'][0]['sections'][0]['type'] = 'Script';
    runProposalJob($invalid, $fixture);

    expect($invalid->refresh()->status)->toBe(SiteProposal::FAILED)
        ->and($invalid->pages)->toBeNull()
        ->and($home->refresh()->content['content'][0]['props']['heading'])->toBe('Keep my manual edit')
        ->and($site->pages()->count())->toBe(2);
});

it('keeps proposals private and scopes nested proposals to their own website', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Private site']);
    $sibling = $owner->sites()->create(['name' => 'Sibling site']);
    $this->actingAs($owner);
    $proposal = makeProposal($site);
    runProposalJob($proposal, proposalFixture());
    expect($proposal->refresh()->status)->toBe(SiteProposal::APPLIED)
        ->and($site->pages()->count())->toBe(2);

    $this->get(route('proposals.show', [$sibling, $proposal]))->assertNotFound();

    $this->actingAs(User::factory()->create());
    foreach ([
        ['GET', 'proposals.index', [$site]],
        ['POST', 'proposals.store', [$site]],
        ['GET', 'proposals.show', [$site, $proposal]],
        ['GET', 'proposals.edit', [$site, $proposal, 0]],
        ['PUT', 'proposals.draft', [$site, $proposal, 0]],
        ['POST', 'proposals.apply', [$site, $proposal]],
    ] as [$method, $name, $parameters]) {
        $this->json($method, route($name, $parameters))->assertNotFound();
    }
});

it('offers the prior proposal brief for explicit import in settings', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio North']);
    $legacyText = "Name: Studio North\nRequested pages: Home, Gallery\nAbout: A pottery studio for local artists.";
    $legacy = $site->proposals()->create([
        'brief' => $legacyText,
        'idempotency_key' => (string) Str::uuid(),
        'status' => SiteProposal::FAILED,
        'source_pages' => [],
    ]);

    $this->actingAs($owner)->get(route('sites.settings', $site))->assertInertia(fn (Assert $view) => $view
        ->where('site.website_brief', null)
        ->missing('previousDetails.public_name')
        ->where('previousDetails.description', 'A pottery studio for local artists.')
        ->missing('previousDetails.pages'));
    $this->get(route('proposals.index', $site))->assertInertia(fn (Assert $view) => $view
        ->where('site.website_brief', null)->missing('previousDetails'));
    expect($legacy->refresh()->brief)->toBe($legacyText);
});

it('leaves generation unavailable without a configured provider key', function () {
    config(['services.openai.key' => null]);
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio North']);

    $this->actingAs($owner)->get(route('proposals.index', $site))->assertInertia(fn (Assert $view) => $view
        ->component('proposals/index')->where('generationAvailable', false));
    $this->post(route('proposals.store', $site), proposalInput())->assertSessionHasErrors('generation');
    Bus::assertNothingDispatched();
    expect($site->proposals()->exists())->toBeFalse();
});

it('sends a strict schema to OpenAI and decodes the Responses API output', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed',
        'output' => [
            ['type' => 'reasoning'],
            ['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode(proposalFixture())]]],
        ],
    ])]);

    $result = app(OpenAiSiteGenerator::class)->generate('Studio North', 'Ceramics workshops.');

    expect($result)->toBe(proposalFixture());
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer fake-test-key')
        && $request['store'] === false
        && $request['text']['format']['strict'] === true
        && $request['text']['format']['schema']['additionalProperties'] === false
        && json_decode($request['input'], true) === ['website_name' => 'Studio North', 'business_brief' => 'Ceramics workshops.']);
});

it('turns generated service and FAQ items into editable validated blocks', function () {
    $output = proposalFixture();
    $output['pages'][0]['sections'][] = [
        'type' => 'Services', 'heading' => 'Our services', 'body' => 'Explore our work.',
        'linkLabel' => null, 'linkUrl' => null,
        'items' => [['title' => 'Roofing', 'body' => 'Discuss your roofing needs.']],
    ];
    $output['pages'][1]['sections'][] = [
        'type' => 'Faq', 'heading' => 'Common questions', 'body' => null,
        'linkLabel' => null, 'linkUrl' => null,
        'items' => [['title' => 'What should I ask?', 'body' => 'Ask about the scope of the work.']],
    ];
    $output['pages'][1]['sections'][] = [
        'type' => 'ContactForm', 'heading' => 'Get in touch', 'body' => 'Tell us about your project.',
        'linkLabel' => null, 'linkUrl' => null, 'items' => [],
    ];

    $pages = ProposalPages::fromProvider($output);

    expect($pages[0]['document']['content'][1]['props']['items'][0]['title'])->toBe('Roofing')
        ->and($pages[1]['document']['content'][1]['props']['items'][0])->toBe([
            'question' => 'What should I ask?', 'answer' => 'Ask about the scope of the work.',
        ])
        ->and($pages[1]['document']['content'][2]['type'])->toBe('ContactForm');
});

it('turns generated layouts, hero buttons, and image choices into validated blocks', function () {
    Storage::fake('site-media');
    $site = User::factory()->create()->sites()->create(['name' => 'Studio North']);
    $output = ['pages' => [
        ['title' => 'Home', 'slug' => 'home', 'sections' => [
            ['type' => 'Hero', 'heading' => 'Studio North', 'body' => 'Ceramics.', 'eyebrow' => 'Ceramics workshops', 'layout' => 'split', 'image' => 'waves',
                'linkLabel' => 'See workshops', 'linkUrl' => '/workshops', 'secondaryLabel' => 'Elsewhere', 'secondaryUrl' => '/nowhere'],
            ['type' => 'Services', 'heading' => 'What we offer', 'layout' => 'icons', 'items' => [['title' => 'Classes', 'body' => 'Group classes.']]],
            ['type' => 'Text', 'heading' => 'Hello', 'body' => 'Welcome.', 'layout' => 'columns'],
            ['type' => 'ImageText', 'heading' => 'The studio', 'body' => 'Our space.', 'image' => 'dunes'],
        ]],
        ['title' => 'Workshops', 'slug' => 'workshops', 'sections' => [
            ['type' => 'Hero', 'heading' => 'Workshops', 'body' => null, 'layout' => 'split', 'image' => 'not-a-style'],
            ['type' => 'Text', 'heading' => 'Learn', 'body' => 'Classes.', 'layout' => 'cards'],
        ]],
    ]];

    $pages = ProposalPages::fromProvider($output, $site);
    [$hero, $services, $text, $imageText] = $pages[0]['document']['content'];

    expect($hero['props'])->toMatchArray(['layout' => 'split', 'eyebrow' => 'Ceramics workshops', 'linkUrl' => '/workshops'])
        ->and($hero['props'])->not->toHaveKeys(['secondaryLabel', 'secondaryUrl'])
        ->and($site->images()->whereKey($hero['props']['assetId'])->exists())->toBeTrue()
        ->and($imageText['props']['assetId'])->not->toBe($hero['props']['assetId'])
        ->and($services['props']['layout'])->toBe('icons')
        ->and($text['props']['layout'])->toBe('columns');

    // Unknown styles leave the slot empty, a split Hero without a picture is centred, and a layout from another block is dropped.
    [$inner, $innerText] = $pages[1]['document']['content'];
    expect($inner['props']['layout'])->toBe('centered')
        ->and($inner['props'])->not->toHaveKey('assetId')
        ->and($innerText['props'])->not->toHaveKey('layout');
});

it('leaves image slots empty when there is no website to hold the art', function () {
    $output = ['pages' => [
        ['title' => 'Home', 'slug' => 'home', 'sections' => [['type' => 'Hero', 'heading' => 'Hi', 'body' => null, 'layout' => 'image', 'image' => 'waves']]],
        ['title' => 'About', 'slug' => 'about', 'sections' => [['type' => 'Text', 'heading' => 'About', 'body' => 'Us.']]],
    ]];

    expect(ProposalPages::fromProvider($output)[0]['document']['content'][0]['props'])->not->toHaveKey('assetId');
});

it('offers the generator the layouts, hero buttons, and image styles the editor supports', function () {
    $schema = (fn () => $this->schema())->call(app(OpenAiSiteGenerator::class));
    $section = $schema['properties']['pages']['items']['properties']['sections']['items']['properties'];

    expect($section['type']['enum'])->toContain('ImageText')
        ->and($section['image']['enum'])->toBe([...array_keys(SampleImages::STYLES), null])
        ->and(array_diff(array_merge(...array_values(ProposalPages::LAYOUTS)), $section['layout']['enum']))->toBe([]);
});

function fakeProposalResponse(array $proposal): array
{
    return [
        'status' => 'completed',
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($proposal)]]]],
    ];
}

it('drafts at the configured effort and then has an editor revise the draft', function () {
    $revised = proposalFixture();
    $revised['pages'][0]['sections'][0]['heading'] = 'Meet the studio';
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
        ->push(fakeProposalResponse(proposalFixture()))
        ->push(fakeProposalResponse($revised))]);

    $result = app(OpenAiSiteGenerator::class)->generate('Studio North', 'Ceramics workshops.');

    expect($result['pages'][0]['sections'][0]['heading'])->toBe('Meet the studio');
    $sent = Http::recorded()->map(fn ($pair) => $pair[0])->values();
    expect($sent)->toHaveCount(2)
        ->and($sent[0]['reasoning']['effort'])->toBe('medium')
        ->and($sent[0]['text']['format']['name'])->toBe('arcane_site_proposal')
        ->and($sent[1]['reasoning']['effort'])->toBe('low')
        ->and($sent[1]['text']['format']['name'])->toBe('arcane_site_critique')
        ->and(json_decode($sent[1]['input'], true)['draft'])->toBe(proposalFixture());
});

it('keeps the draft when the editor pass fails or returns an unusable proposal', function (array $second) {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
        ->push(fakeProposalResponse(proposalFixture()))
        ->push($second)]);

    expect(app(OpenAiSiteGenerator::class)->generate('Studio North', 'Ceramics workshops.'))->toBe(proposalFixture());
})->with([
    'provider error' => [['status' => 'failed']],
    'no home page' => [['status' => 'completed', 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => '{"pages":[{"title":"A","slug":"a","sections":[]},{"title":"B","slug":"b","sections":[]}]}']]]]]],
]);

it('can skip the editor pass and reasoning effort is configurable', function () {
    config(['services.openai.site_critique' => false, 'services.openai.site_effort' => 'high']);
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(fakeProposalResponse(proposalFixture()))]);

    app(OpenAiSiteGenerator::class)->generate('Studio North', 'Ceramics workshops.');

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['reasoning']['effort'] === 'high');
});

it('puts the richer brief details in the saved brief', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Summit Plumbing']);

    $this->actingAs($owner)->put(route('sites.update', $site), ['name' => 'Summit Plumbing', 'website_details' => [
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
