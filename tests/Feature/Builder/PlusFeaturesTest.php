<?php

use App\Jobs\GenerateAssistantReply;
use App\Jobs\GeneratePage;
use App\Mail\ContactConfirmation;
use App\Models\AssistantMessage;
use App\Models\User;
use App\Publishing\SiteSnapshot;
use App\SiteGeneration\AssistantResponder;
use App\SiteGeneration\PageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.openai.key' => 'fake-test-key',
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => 'fake-secret',
        'cashier.webhook.secret' => 'fake-signing-secret',
        'billing.prices' => ['monthly' => 'price_month'],
        'billing.ai.free' => ['generation' => 1, 'edit' => 2, 'message' => 30],
        'billing.ai.plus' => ['generation' => 2, 'edit' => 3, 'message' => 30],
    ]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();

    $this->stopSelling = fn () => config(['billing.prices' => []]);
    $this->grant = fn () => $this->site->forceFill(['custom_domains_enabled' => true])->save();
    $this->edit = fn (?string $key = null, $site = null, $page = null) => $this->actingAs($this->owner->fresh())
        ->postJson(route('assistant.store', [$site ?? $this->site, $page ?? $this->page]), [
            'message' => 'Shorten the headline.',
            'request_key' => $key ?? (string) Str::uuid(),
            'version' => ($page ?? $this->page)->fresh()->draft_version,
        ]);
    $this->left = fn () => $this->actingAs($this->owner->fresh())
        ->getJson(route('assistant.index', [$this->site, $this->page]))->json('editAllowance.remaining');
    $this->canEdit = fn () => AssistantMessage::query()->latest('id')->firstOrFail()->can_edit;
    /** Run the queued job with a stand-in for the provider. */
    $this->finish = function (bool $succeeds): void {
        $turn = AssistantMessage::query()->latest('id')->firstOrFail();
        $responder = Mockery::mock(AssistantResponder::class);
        $expectation = $responder->shouldReceive('respond');
        $succeeds
            ? $expectation->andReturn(['reply' => 'Done.', 'document' => $turn->can_edit ? ['root' => [], 'content' => []] : null, 'pictures' => []])
            : $expectation->andThrow(new RuntimeException('Provider failed.'));
        (new GenerateAssistantReply($turn->id))->handle($responder);
    };
});

it('counts finished AI edits against the free starter allowance and releases failed ones', function () {
    Bus::fake([GenerateAssistantReply::class]);
    $key = (string) Str::uuid();

    ($this->edit)($key)->assertOk();
    ($this->edit)($key)->assertOk();
    expect(($this->left)())->toBe(1);
    ($this->finish)(false);
    expect(($this->left)())->toBe(2);

    foreach (range(1, 2) as $ignored) {
        ($this->edit)()->assertOk();
        ($this->finish)(true);
    }
    ($this->edit)()->assertOk();
    expect(($this->left)())->toBe(0)
        ->and(($this->canEdit)())->toBeFalse()
        ->and(AssistantMessage::count())->toBe(4);
});

it('shares the free allowance across websites and does not refund deleted ones', function () {
    Bus::fake([GenerateAssistantReply::class]);
    ($this->edit)();
    ($this->finish)(true);
    ($this->edit)();
    ($this->finish)(true);

    $this->actingAs($this->owner)->delete(route('sites.destroy', $this->site));
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Second']);
    $second = $this->owner->sites()->sole();

    ($this->edit)(site: $second, page: $second->pages()->sole())->assertOk();
    expect(($this->canEdit)())->toBeFalse();
});

it('lets an account add a website only once every existing one has Plus', function () {
    $add = fn () => $this->actingAs($this->owner->fresh())->post(route('sites.store'), ['name' => 'Another']);
    $blocking = fn () => $this->actingAs($this->owner->fresh())->get(route('dashboard'))->viewData('page')['props']['upgradeToAdd'];

    $add()->assertSessionHasErrors('name');
    expect($this->owner->sites()->count())->toBe(1)
        ->and($blocking())->toBe(['name' => 'Pottery Studio', 'count' => 1]);

    ($this->grant)();
    expect($blocking())->toBeNull();
    $add()->assertSessionHasNoErrors();
    // The new website is Free, so it now blocks the next one.
    $add()->assertSessionHasErrors('name');
    expect($this->owner->sites()->count())->toBe(2);
});

it('does not count another account\'s websites', function () {
    $other = User::factory()->create();

    $this->actingAs($other)->post(route('sites.store'), ['name' => 'Theirs'])->assertSessionHasNoErrors();

    expect($other->sites()->count())->toBe(1);
});

it('does not limit websites where Plus is not sold', function () {
    ($this->stopSelling)();

    $this->actingAs($this->owner->fresh())->post(route('sites.store'), ['name' => 'Another'])->assertSessionHasNoErrors();

    expect($this->owner->sites()->count())->toBe(2);
});

it('gives a Plus website its own allowance each month', function () {
    Bus::fake([GenerateAssistantReply::class]);
    ($this->grant)();

    foreach (range(1, 3) as $ignored) {
        ($this->edit)()->assertOk();
        ($this->finish)(true);
    }
    ($this->edit)()->assertOk();
    expect(($this->canEdit)())->toBeFalse();
    ($this->finish)(true);

    $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDay());
    expect(($this->left)())->toBe(3);
    ($this->edit)()->assertOk();
    expect(($this->canEdit)())->toBeTrue();
});

it('limits page generation the same way', function () {
    Bus::fake([GeneratePage::class]);
    $this->site->update(['website_brief' => 'A pottery studio with weekend classes.']);
    $generate = fn () => $this->actingAs($this->owner->fresh())
        ->post(route('page-generations.store', $this->site), ['title' => 'Classes', 'slug' => 'classes', 'request_key' => (string) Str::uuid()]);

    $generate()->assertSessionHasNoErrors();
    $generate()->assertSessionHasErrors('generation');

    $generator = Mockery::mock(PageGenerator::class);
    $generator->shouldReceive('generate')->andThrow(new RuntimeException('Provider failed.'));
    (new GeneratePage($this->site->pageGenerations()->sole()->id))->handle($generator);

    $generate()->assertSessionHasNoErrors();
});

it('limits nothing where Plus is not sold', function () {
    Bus::fake([GenerateAssistantReply::class]);
    ($this->stopSelling)();

    foreach (range(1, 4) as $ignored) {
        ($this->edit)()->assertOk();
        ($this->finish)(true);
    }

    $this->actingAs($this->owner)->getJson(route('assistant.index', [$this->site, $this->page]))
        ->assertJsonPath('allowance', null)
        ->assertJsonPath('editAllowance', null);
    expect(DB::table('ai_allowance_uses')->count())->toBe(0);
});

/** Publish a contact form and return a way to send it a message. */
function publishedForm(array $props = ['confirmation' => true]): Closure
{
    $test = test();
    $document = ['root' => [], 'content' => [[
        'type' => 'ContactForm',
        'props' => ['id' => 'questions', 'heading' => 'Ask us', 'body' => null] + $props,
    ]]];
    $test->actingAs($test->owner)->putJson(route('pages.draft', [$test->site, $test->page]), ['document' => $document, 'version' => 1])->assertOk();
    $site = $test->site->refresh();
    $test->post(route('publications.store', $site), [
        'subdomain' => 'pottery',
        'homepage' => $test->page->id,
        'source' => SiteSnapshot::fingerprint($site, $site->pages()->oldest('id')->get()),
        'version' => $site->publication_version,
    ])->assertRedirect();
    $publication = $site->refresh()->live_publication_id;

    return fn (string $email = 'alex@example.test') => $test->postJson('http://pottery.sites.example.test/_contact/home', [
        'publication' => $publication,
        'form' => 'questions',
        'name' => 'Visit http://spam.test',
        'email' => $email,
        'message' => 'Buy things at http://spam.test',
    ])->assertCreated();
}

it('emails a visitor a confirmation that repeats nothing they typed', function () {
    Mail::fake();
    ($this->grant)();
    $send = publishedForm(['confirmation' => true, 'confirmationMessage' => 'Thanks & see you soon.', 'confirmationSignOff' => 'Sam']);

    $send();

    Mail::assertSent(ContactConfirmation::class, function (ContactConfirmation $mail) {
        $mail->assertHasTo('alex@example.test')->assertHasReplyTo($this->owner->email)
            ->assertSeeInText('Thanks & see you soon.')->assertSeeInText('Sam')
            ->assertDontSeeInText('spam.test');

        return true;
    });
});

it('has visitor replies go to the confirmed notification address', function (bool $confirmed) {
    Mail::fake();
    ($this->grant)();
    $this->site->forceFill([
        'contact_notifications_enabled' => false,
        'contact_notification_email' => 'desk@example.test',
        'contact_notification_email_verified_at' => $confirmed ? now() : null,
    ])->save();

    publishedForm(['confirmation' => true])();

    Mail::assertSent(ContactConfirmation::class, fn (ContactConfirmation $mail) => $mail->hasReplyTo($confirmed ? 'desk@example.test' : $this->owner->email));
})->with([true, false]);

it('sends one confirmation per recipient a day and stops at the account limit', function () {
    Mail::fake();
    ($this->grant)();
    config(['billing.confirmations.per_day' => 2]);
    $send = publishedForm();

    $send();
    $send('ALEX@example.test');
    Mail::assertSent(ContactConfirmation::class, 1);

    // Deleting the message does not free up the allowance.
    $this->site->contactSubmissions()->delete();
    $send('sam@example.test');
    $send('kim@example.test');
    Mail::assertSent(ContactConfirmation::class, 2);
    expect($this->site->contactSubmissions()->count())->toBe(2);
});

it('sends no confirmation from a Free website or a form with it off', function (bool $plus, array $props) {
    Mail::fake();
    if ($plus) {
        ($this->grant)();
    }

    publishedForm($props)();

    Mail::assertNotSent(ContactConfirmation::class);
    expect($this->site->contactSubmissions()->count())->toBe(1);
})->with([
    'free website' => [false, ['confirmation' => true]],
    'turned off' => [true, ['confirmation' => false]],
    'never set' => [true, []],
]);

it('sends confirmations where Plus is not sold', function () {
    Mail::fake();
    ($this->stopSelling)();

    publishedForm()();

    Mail::assertSent(ContactConfirmation::class, 1);
});

it('keeps the message when its emails cannot be queued', function () {
    ($this->grant)();
    $send = publishedForm();
    Bus::shouldReceive('dispatch')->twice()->andThrow(new RuntimeException('Queue down.'));

    $send();

    expect($this->site->contactSubmissions()->count())->toBe(1);
});

it('badges a Free website until it has Plus', function () {
    $send = publishedForm([]);
    $badge = fn () => $this->get('http://pottery.sites.example.test/')->assertOk()->viewData('payload')['badge'];

    expect($badge())->toBe(config('app.url'));
    ($this->grant)();
    expect($badge())->toBeNull();

    $this->site->forceFill(['custom_domains_enabled' => false])->save();
    ($this->stopSelling)();
    expect($badge())->toBeNull();
});

it('tells the editor whether confirmations need Plus', function () {
    $needs = fn (bool $expected) => $this->actingAs($this->owner->fresh())->get(route('pages.edit', [$this->site, $this->page]))
        ->assertInertia(fn (Assert $page) => $page->where('design.confirmationsNeedPlus', $expected));

    $needs(true);
    ($this->grant)();
    $needs(false);
});
