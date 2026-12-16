<?php

use App\Jobs\GenerateAssistantReply;
use App\Jobs\GeneratePage;
use App\Models\AiUsageRecord;
use App\Models\User;
use App\SiteGeneration\AssistantResponder;
use App\SiteGeneration\PageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.openai.key' => 'fake-test-key']);
    Bus::fake([GenerateAssistantReply::class, GeneratePage::class]);
    Http::preventStrayRequests();

    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->draft = $this->site->pages()->sole();
});

/** @param array<string, mixed> $output */
function fakeProviderResponse(array $output, string $status = 'completed', int $code = 200): void
{
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => $status,
        'model' => 'test-model-2026',
        'usage' => [
            'input_tokens' => 1200,
            'input_tokens_details' => ['cached_tokens' => 200],
            'output_tokens' => 800,
            'output_tokens_details' => ['reasoning_tokens' => 300],
            'total_tokens' => 2000,
        ],
        'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text',
            'text' => json_encode($output, JSON_THROW_ON_ERROR),
        ]]]],
    ], $code)]);
}

function requestPageEdit(string $key): void
{
    test()->postJson(route('assistant.store', [test()->site, test()->draft]), [
        'message' => 'Shorten the headline.', 'version' => 1, 'request_key' => $key,
    ])->assertOk();
}

function runLatestPageEdit(): void
{
    $turn = test()->draft->assistantMessages()->latest('id')->firstOrFail();
    (new GenerateAssistantReply($turn->id))->handle(app(AssistantResponder::class));
}

it('records one call against the account, website and request', function () {
    $key = (string) Str::uuid();
    requestPageEdit($key);
    requestPageEdit($key);
    fakeProviderResponse(['reply' => 'Done.', 'change_page' => false, 'sections' => [], 'field_edits' => []]);
    runLatestPageEdit();
    runLatestPageEdit();

    expect(AiUsageRecord::query()->sole()->only([
        'user_id', 'site_id', 'request_key', 'operation', 'model',
        'input_tokens', 'cached_input_tokens', 'output_tokens', 'reasoning_tokens',
    ]))->toBe([
        'user_id' => $this->owner->id,
        'site_id' => $this->site->id,
        'request_key' => $key,
        'operation' => 'arcane_assistant',
        'model' => 'test-model-2026',
        'input_tokens' => 1200,
        'cached_input_tokens' => 200,
        'output_tokens' => 800,
        'reasoning_tokens' => 300,
    ]);
});

it('records page generation', function () {
    $this->site->update(['website_brief' => 'Studio North offers ceramics workshops.']);
    $key = (string) Str::uuid();
    $this->post(route('page-generations.store', $this->site), ['title' => 'Workshops', 'slug' => 'workshops', 'request_key' => $key])
        ->assertRedirect();
    fakeProviderResponse(['sections' => []]);
    (new GeneratePage($this->site->pageGenerations()->sole()->id))->handle(app(PageGenerator::class));

    // The draft and the editor pass are separate provider calls, recorded apart so their cost can be compared.
    $records = AiUsageRecord::query()->orderBy('id')->get();
    expect($records->pluck('operation')->all())->toBe(['arcane_page_generation', 'arcane_page_critique'])
        ->and($records->pluck('user_id')->unique()->all())->toBe([$this->owner->id])
        ->and($records->pluck('site_id')->unique()->all())->toBe([$this->site->id])
        ->and($records->pluck('request_key')->unique()->all())->toBe([$key]);
});

it('records billed calls whose output is unusable', function (array $output, string $status) {
    requestPageEdit((string) Str::uuid());
    fakeProviderResponse($output, $status);
    runLatestPageEdit();

    expect($this->draft->assistantMessages()->sole()->status)->toBe('failed')
        ->and(AiUsageRecord::query()->sole()->output_tokens)->toBe(800);
})->with([
    'incomplete response' => [[], 'incomplete'],
    'reply that fails validation' => [['sections' => 'none'], 'completed'],
]);

it('records nothing when the provider reports no usage', function () {
    requestPageEdit((string) Str::uuid());
    Http::fake(['https://api.openai.com/v1/responses' => Http::response(['error' => []], 500)]);
    runLatestPageEdit();

    expect($this->draft->assistantMessages()->sole()->status)->toBe('failed')
        ->and(AiUsageRecord::query()->count())->toBe(0);
});

it('keeps usage after the website and account are deleted', function () {
    requestPageEdit((string) Str::uuid());
    fakeProviderResponse(['reply' => 'Done.', 'change_page' => false, 'sections' => [], 'field_edits' => []]);
    runLatestPageEdit();
    $siteId = $this->site->id;

    $this->site->delete();
    expect(AiUsageRecord::query()->sole()->site_id)->toBe($siteId);

    $this->owner->delete();
    expect(AiUsageRecord::query()->sole()->user_id)->toBeNull();
});
