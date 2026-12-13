<?php

use App\Jobs\GenerateSiteProposal;
use App\Models\Site;
use App\Models\SiteProposal;
use App\Models\User;
use App\SiteGeneration\OpenAiSiteGenerator;
use App\SiteGeneration\ProposalPages;
use App\SiteGeneration\SiteGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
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
    return ['brief' => 'Studio North offers ceramics workshops and private lessons.', 'request_key' => (string) Str::uuid()];
}

it('assembles a personal website brief for its owner without inventing optional details', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Alex']);
    $site = $owner->sites()->sole();
    $answers = ['kind' => 'Personal', 'name' => 'Alex', 'description' => 'A portfolio of my nature photography.', 'pages' => 'Home, About, Projects'];

    $this->actingAs($owner)->postJson(route('proposals.brief', $site), $answers)
        ->assertOk()->assertJsonPath('brief', "Website type: Personal\nName: Alex\nAbout: A portfolio of my nature photography.\nRequested pages: Home, About, Projects");
    $this->actingAs(User::factory()->create())->postJson(route('proposals.brief', $site), $answers)->assertNotFound();
    $this->actingAs($owner)->postJson(route('proposals.brief', $site), array_replace($answers, ['kind' => 'invalid']))->assertUnprocessable();
});

function makeProposal(Site $site): SiteProposal
{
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

it('queues one proposal per request and applies only the saved review after owner approval', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $home = $site->pages()->sole();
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

    runProposalJob($proposal, proposalFixture());

    $this->get(route('proposals.show', $params))->assertInertia(fn (Assert $view) => $view
        ->component('proposals/show')
        ->where('proposal.status', SiteProposal::READY)
        ->where('pages.0.replaces', 'Home')
        ->where('pages.1.replaces', null));

    $this->get(route('proposals.edit', [$site, $proposal, 0]))->assertInertia(fn (Assert $view) => $view
        ->component('builder/proposal-edit')
        ->has('pages', 2)
        ->where('pages.1.slug', 'workshops')
        ->where('document.content.0.props.heading', 'Meet Studio North'));

    expect($home->refresh()->title)->toBe('Home')
        ->and($site->pages()->count())->toBe(1);

    $proposal->refresh();
    $document = $proposal->pages[0]['document'];
    $document['content'][0]['props']['heading'] = 'Review approved this heading';
    $endpoint = route('proposals.draft', [$site, $proposal, 0]);

    $this->putJson($endpoint, ['version' => 1, 'document' => $document])
        ->assertOk()->assertJsonPath('version', 2);
    $this->putJson($endpoint, ['version' => 1, 'document' => $document])->assertConflict();
    $this->post(route('proposals.apply', $params), ['version' => 1])->assertSessionHasErrors('version');
    expect($site->pages()->count())->toBe(1);

    $this->post(route('proposals.apply', $params), ['version' => 2])->assertRedirect(route('proposals.show', $params));
    $this->post(route('proposals.apply', $params), ['version' => 2])->assertRedirect(route('proposals.show', $params));
    expect($home->refresh()->content['content'][0]['props']['heading'])->toBe('Review approved this heading')
        ->and($home->draft_version)->toBe(2)
        ->and($home->revisions()->sole()->source)->toBe('site_proposal')
        ->and($site->pages()->where('slug', 'workshops')->count())->toBe(1)
        ->and($proposal->refresh()->status)->toBe(SiteProposal::APPLIED);
    $this->putJson($endpoint, ['version' => 2, 'document' => $document])->assertConflict();
});

it('rolls back the whole proposal when an affected slug changes before approval', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $site = $owner->sites()->sole();
    $proposal = makeProposal($site);
    runProposalJob($proposal, proposalFixture());

    $this->post(route('pages.store', $site), ['title' => 'Manual workshops', 'slug' => 'workshops'])->assertRedirect();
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
        ->and($site->pages()->count())->toBe(1);
});

it('keeps proposals private and scopes nested proposals to their own website', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Private site']);
    $sibling = $owner->sites()->create(['name' => 'Sibling site']);
    $this->actingAs($owner);
    $proposal = makeProposal($site);
    runProposalJob($proposal, proposalFixture());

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

it('leaves generation unavailable without a configured provider key', function () {
    config(['services.openai.key' => null]);
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio North']);

    $this->actingAs($owner)->get(route('proposals.index', $site))->assertInertia(fn (Assert $view) => $view
        ->component('proposals/index')->where('generationAvailable', false));
    $this->post(route('proposals.store', $site), proposalInput())->assertSessionHasErrors('brief');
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
