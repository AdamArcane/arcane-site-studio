<?php

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.openai.key' => 'fake-test-key',
        'services.openai.rewrite_model' => 'small-test-model',
    ]);
    Http::preventStrayRequests();

    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->draft = $this->site->pages()->sole();
    $this->url = route('field-rewrites.store', [$this->site, $this->draft]);
    $this->input = ['block_type' => 'Hero', 'field' => 'heading', 'text' => 'Come and learn ceramics with us', 'action' => 'shorten'];
});

function fakeRewrite(string $text, int $status = 200): void
{
    Http::fake(['https://api.openai.com/v1/responses' => Http::response([
        'status' => 'completed',
        'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
        'output' => [['type' => 'message', 'content' => [[
            'type' => 'output_text',
            'text' => json_encode(['text' => $text], JSON_THROW_ON_ERROR),
        ]]]],
    ], $status)]);
}

function sellPlus(int $free): void
{
    config([
        'cashier.secret' => 'sk_test_fake',
        'cashier.webhook.secret' => 'whsec_fake',
        'billing.prices' => ['monthly' => 'price_month'],
        'billing.ai.free' => ['generation' => 1, 'edit' => 1, 'rewrite' => $free],
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
    ]);
}

it('returns a suggestion without saving the draft', function () {
    fakeRewrite("Learn ceramics\nwith us");
    $before = $this->draft->only('content', 'draft_version');

    $this->postJson($this->url, $this->input)->assertOk()
        ->assertJsonPath('suggestion', 'Learn ceramics with us')
        ->assertJsonPath('allowance', null);

    expect($this->draft->refresh()->only('content', 'draft_version'))->toEqual($before)
        ->and(AiUsageRecord::query()->sole()->operation)->toBe('arcane_field_rewrite');
    Http::assertSent(fn (Request $request) => $request['model'] === 'small-test-model'
        && $request['store'] === false);
});

it('can make text longer', function () {
    fakeRewrite('Come and learn the craft of ceramics with us');

    $this->postJson($this->url, [...$this->input, 'action' => 'lengthen'])->assertOk();
    Http::assertSent(fn (Request $request) => str_contains($request['input'], 'longer'));
});

it('accepts list item fields', function () {
    fakeRewrite('When are you open?');

    $this->postJson($this->url, [...$this->input, 'block_type' => 'Faq', 'field' => 'items.question'])->assertOk();
});

it('refuses fields that hold facts, links, or other people\'s words', function (string $block, string $field) {
    $this->postJson($this->url, [...$this->input, 'block_type' => $block, 'field' => $field])
        ->assertUnprocessable()->assertJsonValidationErrors('field');
})->with([
    ['Hero', 'linkUrl'],
    ['BusinessInfo', 'hours'],
    ['Testimonials', 'items.quote'],
    ['Team', 'items.name'],
]);

it('limits the text and needs an instruction for a custom request', function () {
    $this->postJson($this->url, [...$this->input, 'text' => str_repeat('a', 2001)])
        ->assertJsonValidationErrors('text');
    $this->postJson($this->url, [...$this->input, 'action' => 'custom'])
        ->assertJsonValidationErrors('instruction');
});

it('hides another account\'s website', function () {
    $this->actingAs(User::factory()->create())->postJson($this->url, $this->input)->assertNotFound();
});

it('rejects a page from another website', function () {
    $other = User::factory()->create();
    $this->actingAs($other)->post(route('sites.store'), ['name' => 'Elsewhere']);

    $this->postJson(route('field-rewrites.store', [$other->sites()->sole(), $this->draft]), $this->input)
        ->assertNotFound();
});

it('counts returned suggestions and stops at the allowance', function () {
    sellPlus(free: 1);
    fakeRewrite('Learn ceramics');

    $this->postJson($this->url, $this->input)->assertOk()->assertJsonPath('allowance.remaining', 0);
    $this->postJson($this->url, $this->input)->assertUnprocessable()->assertJsonValidationErrors('text');
    Http::assertSentCount(1);
    expect(AiAllowance::for($this->site, AiAllowance::EDIT)['remaining'])->toBe(1);
});

it('does not count a failed or unusable suggestion', function (string $text, int $status) {
    sellPlus(free: 1);
    fakeRewrite($text, $status);

    $this->postJson($this->url, $this->input)->assertStatus(502);
    expect(AiAllowance::for($this->site, AiAllowance::REWRITE)['remaining'])->toBe(1);
})->with([
    'provider error' => ['Fine', 500],
    'too long for a heading' => [str_repeat('a', 161), 200],
    'empty' => ['  ', 200],
]);

it('limits how fast one user can ask', function () {
    fakeRewrite('Learn ceramics');

    foreach (range(1, 15) as $ignored) {
        $this->postJson($this->url, $this->input)->assertOk();
    }
    $this->postJson($this->url, $this->input)->assertTooManyRequests();
});

it('rewrites formatted body text and keeps its markup', function () {
    fakeRewrite('<p>We <strong>love</strong> clay.</p><ul><li><p>Classes</p></li></ul>');

    $this->postJson($this->url, [...$this->input, 'block_type' => 'Text', 'field' => 'bodyHtml', 'text' => '<p>We <strong>really</strong> love clay.</p>'])
        ->assertOk()
        ->assertJsonPath('suggestion', '<p>We <strong>love</strong> clay.</p><ul><li><p>Classes</p></li></ul>');
});

it('refuses unsafe or empty formatted text in either direction', function () {
    $input = [...$this->input, 'block_type' => 'Text', 'field' => 'bodyHtml'];
    fakeRewrite('<p onclick="alert(1)">Clay</p>');

    $this->postJson($this->url, [...$input, 'text' => '<img src=x onerror=alert(1)>'])->assertJsonValidationErrors('text');
    $this->postJson($this->url, [...$input, 'text' => '<p></p>'])->assertJsonValidationErrors('text');
    $this->postJson($this->url, [...$input, 'text' => '<p>Clay</p>'])->assertStatus(502);
});

$linkedText = ['block_type' => 'Text', 'field' => 'bodyHtml', 'text' => '<p>Read <a href="https://example.com/guide">our guide</a>.</p>'];

it('keeps existing links when rewriting formatted text', function () use ($linkedText) {
    fakeRewrite('<p>See <a href="https://example.com/guide">the guide</a>.</p>');

    $this->postJson($this->url, [...$this->input, ...$linkedText])->assertOk()
        ->assertJsonPath('suggestion', '<p>See <a href="https://example.com/guide">the guide</a>.</p>');
});

it('refuses a rewrite that adds or changes a link', function (string $suggestion) use ($linkedText) {
    fakeRewrite($suggestion);

    $this->postJson($this->url, [...$this->input, ...$linkedText])->assertStatus(502);
})->with([
    'a new link' => '<p>See <a href="https://evil.example/">the guide</a>.</p>',
    'a script link' => '<p>See <a href="javascript:alert(1)">the guide</a>.</p>',
    'an extra link' => '<p><a href="https://example.com/guide">A</a> <a href="https://example.com/other">B</a></p>',
]);
