<?php

use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaApi;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Jobs\ReconcileNinjaAccount;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'billing.provider' => 'invoice_ninja',
        'billing.account_plans' => true,
        'billing.ninja.url' => 'https://ninja.test',
        'billing.ninja.portal_url' => 'https://ninja.test',
        'billing.ninja.token' => 'test-token',
        'billing.ninja.webhook_token' => str_repeat('a', 48),
        'billing.ninja.checkout_enabled' => true,
        'billing.ninja.plans' => ['monthly' => 'plan_monthly'],
        'billing.ninja.usd_currency_id' => '1',
        'billing.ninja.grace_days' => 7,
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => null,
        'cashier.webhook.secret' => null,
    ]);
    Http::preventStrayRequests();
    $this->owner = User::factory()->create();
    $this->site = $this->owner->sites()->create(['name' => 'Studio North']);
    $this->account = NinjaBillingAccount::query()->create([
        'user_id' => $this->owner->id,
        'reference' => 'AS-account',
        'client_id' => 'client1',
        'contact_id' => 'contact1',
    ]);
    $this->subscription = NinjaSubscription::query()->create([
        'ninja_billing_account_id' => $this->account->id,
        'reference' => 'AS-order',
        'recurring_id' => 'recurring1',
        'interval' => 'monthly',
        'plan_id' => 'plan_monthly',
        'product_key' => 'AS-PLUS-M',
        'amount' => 1000,
        'status' => 'pending',
    ]);
    $this->recurring = [
        'id' => 'recurring1', 'client_id' => 'client1',
        'subscription_id' => 'plan_monthly', 'number' => 'native-order',
        'frequency_id' => '5', 'status_id' => '2',
        'is_deleted' => false,
    ];
    $this->invoice = [
        'id' => 'invoice1', 'client_id' => 'client1',
        'recurring_id' => 'recurring1', 'subscription_id' => 'plan_monthly',
        'status_id' => '4', 'amount' => 10, 'balance' => 0,
        'paid_to_date' => 10, 'date' => today('UTC')->toDateString(),
        'is_deleted' => false,
        'line_items' => [['product_key' => 'AS-PLUS-M', 'quantity' => 1, 'cost' => 10]],
    ];
    $this->fakeReads = function (array $invoices, ?array $recurring = null): void {
        Http::fake(fn (Request $request) => str_contains($request->url(), '/recurring_invoices/')
            ? Http::response(['data' => $recurring ?? $this->recurring])
            : Http::response(['data' => $invoices, 'meta' => ['pagination' => ['total_pages' => 1]]]));
    };
});

it('never grants access for an unpaid order or a return from checkout', function () {
    expect($this->site->fresh()->hasPlus())->toBeFalse();
    expect(Billing::selling())->toBeTrue();

    ($this->fakeReads)([array_replace($this->invoice, ['status_id' => '2', 'balance' => 10, 'paid_to_date' => 0])]);
    app(InvoiceNinjaBilling::class)->reconcile($this->subscription);

    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('recomputes coverage from verified invoice dates and is safe on duplicate delivery', function () {
    ($this->fakeReads)([$this->invoice]);
    $billing = app(InvoiceNinjaBilling::class);
    $billing->reconcile($this->subscription);
    $coverage = $this->subscription->fresh()->paid_until->toDateTimeString();
    $billing->reconcile($this->subscription->fresh());

    expect($this->site->fresh()->hasPlus())->toBeTrue()
        ->and($this->subscription->fresh()->paid_until->toDateTimeString())->toBe($coverage);
});

it('rejects partial, reversed, wrong client, and incorrect product or amount records', function (array $changes) {
    ($this->fakeReads)([array_replace($this->invoice, $changes)]);
    app(InvoiceNinjaBilling::class)->reconcile($this->subscription);
    expect($this->site->fresh()->hasPlus())->toBeFalse();
})->with([
    'partial' => [['status_id' => '3', 'balance' => 1, 'paid_to_date' => 9]],
    'refunded' => [['paid_to_date' => 0]],
    'reversed' => [['status_id' => '6']],
    'wrong client' => [['client_id' => 'other']],
    'wrong order' => [['recurring_id' => 'other']],
    'wrong product' => [['line_items' => [['product_key' => 'wrong', 'quantity' => 1, 'cost' => 10]]]],
    'wrong amount' => [['amount' => 1, 'paid_to_date' => 1]],
]);

it('retains paid coverage when the provider fails and keeps hosted limits on', function () {
    $this->subscription->forceFill(['paid_until' => now()->addDays(20), 'status' => 'active'])->save();
    Http::fake(['*' => Http::response([], 503)]);
    app(ReconcileNinjaAccount::class, ['accountId' => $this->account->id])->handle(app(InvoiceNinjaBilling::class));

    expect($this->site->fresh()->hasPlus())->toBeTrue()
        ->and($this->account->fresh()->sync_error)->not->toBeNull();
    config(['billing.ninja.token' => null, 'billing.ninja.checkout_enabled' => false]);
    expect(Billing::selling())->toBeTrue();
});

it('gives a previously paid renewal a bounded grace period but not a cancelled plan', function () {
    $this->subscription->forceFill(['paid_until' => now()->subDays(2), 'status' => 'past_due'])->save();
    expect($this->site->fresh()->hasPlus())->toBeTrue();
    $this->subscription->forceFill(['status' => 'cancelled'])->save();
    expect($this->site->fresh()->hasPlus())->toBeFalse();
    $this->subscription->forceFill(['status' => 'past_due', 'paid_until' => now()->subDays(8)])->save();
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('queues authenticated reconciliation rather than trusting the native payment webhook', function () {
    Queue::fake();
    $url = route('invoice-ninja.webhook');
    $this->postJson($url, ['client' => 'client1', 'context' => 'recurring_purchase'])->assertForbidden();
    Queue::assertNothingPushed();

    $this->postJson($url, ['client' => 'client1', 'context' => 'recurring_purchase', 'status_id' => '4'], [
        'X-Arcane-Webhook-Token' => str_repeat('a', 48),
    ])->assertAccepted();
    Queue::assertPushed(ReconcileNinjaAccount::class, fn ($job) => $job->accountId === $this->account->id);
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('gives all websites on the verified account the same paid entitlement', function () {
    $second = $this->owner->sites()->create(['name' => 'Second']);
    $other = User::factory()->create()->sites()->create(['name' => 'Other']);
    ($this->fakeReads)([$this->invoice]);
    app(InvoiceNinjaBilling::class)->reconcile($this->subscription);

    expect($second->fresh()->hasPlus())->toBeTrue()
        ->and($other->fresh()->hasPlus())->toBeFalse();
});

it('rejects a native invoice belonging to a different plan', function () {
    ($this->fakeReads)([array_replace($this->invoice, ['subscription_id' => 'different'])]);
    app(InvoiceNinjaBilling::class)->reconcile($this->subscription);
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('refuses unsafe native purchase redirects', function () {
    expect(fn () => app(InvoiceNinjaApi::class)->portalLink('https://ninja.test.evil.test/purchase'))
        ->toThrow(InvoiceNinjaException::class);
    expect(app(InvoiceNinjaApi::class)->portalLink('https://ninja.test/purchase'))
        ->toBe('https://ninja.test/purchase');
});

it('blocks native checkout for accounts without a verified client link', function () {
    $other = User::factory()->create();
    expect(fn () => app(InvoiceNinjaBilling::class)->checkout($other, 'monthly'))
        ->toThrow(InvoiceNinjaException::class);
    Http::assertNothingSent();
});

it('blocks checkout while the account already has a subscription', function () {
    Http::fake(['*' => Http::response(['data' => [
        'id' => 'client1', 'settings' => ['currency_id' => '1'],
        'contacts' => [['id' => 'contact1', 'email' => $this->owner->email]],
    ]])]);
    expect(fn () => app(InvoiceNinjaBilling::class)->checkout($this->owner, 'monthly'))
        ->toThrow(InvoiceNinjaException::class);
});

it('uses the configured native purchase page without creating a recurring invoice', function () {
    $this->subscription->delete();
    Http::fake(function (Request $request) {
        expect($request->method())->toBe('GET');

        return match (true) {
            str_contains($request->url(), '/clients/client1') => Http::response(['data' => [
                'id' => 'client1', 'settings' => ['currency_id' => '1'],
                'contacts' => [['id' => 'contact1', 'email' => $this->owner->email]],
            ]]),
            str_contains($request->url(), '/subscriptions/plan_monthly') => Http::response(['data' => [
                'id' => 'plan_monthly', 'frequency_id' => '5', 'currency_id' => '1',
                'recurring_product_ids' => 'product1', 'registration_required' => true,
                'purchase_page' => 'https://ninja.test/client/subscriptions/plan_monthly/purchase',
            ]]),
            str_contains($request->url(), '/products/product1') => Http::response(['data' => [
                'id' => 'product1', 'product_key' => 'AS-PLUS-M', 'cost' => 0, 'price' => 10,
            ]]),
            default => Http::response(['data' => [], 'meta' => ['pagination' => ['total_pages' => 1]]]),
        };
    });

    expect(app(InvoiceNinjaBilling::class)->checkout($this->owner, 'monthly'))
        ->toBe('https://ninja.test/client/subscriptions/plan_monthly/purchase')
        ->and(NinjaSubscription::query()->count())->toBe(0);
});

it('handles native payment link webhook envelopes without granting entitlements', function () {
    Queue::fake();
    $url = route('invoice-ninja.webhook');
    $headers = ['X-Arcane-Webhook-Token' => str_repeat('a', 48)];

    $this->postJson($url, ['body' => ['context' => 'is_eligible', 'client' => 'unknown', 'contact' => 'contact1', 'subscription' => 'plan_monthly']], $headers)
        ->assertOk()->assertJsonPath('status_code', 403);
    Queue::assertNothingPushed();

    $this->postJson($url, ['body' => ['context' => 'recurring_purchase', 'client' => 'client1', 'status_id' => '4']], $headers)
        ->assertAccepted();
    Queue::assertPushed(ReconcileNinjaAccount::class, fn ($job) => $job->accountId === $this->account->id);
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('answers an eligible purchase with the exact Success message Invoice Ninja requires', function () {
    $this->mock(InvoiceNinjaBilling::class, function ($mock) {
        $mock->shouldReceive('eligible')->once()
            ->withArgs(fn (NinjaBillingAccount $account, string $contact, string $plan) => $account->is($this->account) && $contact === 'contact1' && $plan === 'plan_monthly')
            ->andReturnTrue();
    });

    $this->postJson(route('invoice-ninja.webhook'), ['body' => ['context' => 'is_eligible', 'client' => 'client1', 'contact' => 'contact1', 'subscription' => 'plan_monthly']], ['X-Arcane-Webhook-Token' => str_repeat('a', 48)])
        ->assertOk()
        ->assertExactJson(['status_code' => 200, 'message' => 'Success']);
});

it('tells a buyer who just checked out that the plan is being confirmed, and asks for a fresh sync', function () {
    $this->withoutVite();
    Queue::fake();
    $this->subscription->delete();
    Cache::put('billing-awaiting-'.$this->owner->id, true, now()->addMinutes(15));

    $this->actingAs($this->owner)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('awaitingPayment', true)->where('plan', 'free'));
    Queue::assertPushed(ReconcileNinjaAccount::class, fn ($job) => $job->accountId === $this->account->id);

    // A second poll within a few seconds does not queue another sync.
    $this->actingAs($this->owner)->get(route('billing.edit'));
    Queue::assertPushed(ReconcileNinjaAccount::class, 1);
});

it('does not show the waiting state on an ordinary visit', function () {
    $this->withoutVite();
    Queue::fake();
    $this->subscription->delete();

    $this->actingAs($this->owner)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('awaitingPayment', false));
    Queue::assertNothingPushed();
});

it('stops waiting once the plan is active', function () {
    $this->withoutVite();
    Queue::fake();
    Cache::put('billing-awaiting-'.$this->owner->id, true, now()->addMinutes(15));
    $this->subscription->forceFill(['status' => 'active', 'paid_until' => now()->addMonth()])->save();

    $this->actingAs($this->owner)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('awaitingPayment', false)->where('plan', 'plus'));
    expect(Cache::has('billing-awaiting-'.$this->owner->id))->toBeFalse();
    Queue::assertNothingPushed();
});

it('remembers a cancellation from the portal so the plan page can catch up', function () {
    Queue::fake();
    $headers = ['X-Arcane-Webhook-Token' => str_repeat('a', 48)];

    $this->postJson(route('invoice-ninja.webhook'), ['body' => ['context' => 'cancellation', 'client' => 'client1']], $headers)
        ->assertAccepted();
    expect(Cache::has('billing-cancelling-'.$this->owner->id))->toBeTrue();
    Queue::assertPushed(ReconcileNinjaAccount::class, fn ($job) => $job->accountId === $this->account->id);

    // An unknown client leaves no marker.
    Cache::forget('billing-cancelling-'.$this->owner->id);
    $this->postJson(route('invoice-ninja.webhook'), ['body' => ['context' => 'cancellation', 'client' => 'unknown']], $headers)->assertAccepted();
    expect(Cache::has('billing-cancelling-'.$this->owner->id))->toBeFalse();
});

it('waits for a reported cancellation, then says the plan is cancelled but paid through', function () {
    $this->withoutVite();
    Queue::fake();
    $this->subscription->forceFill(['status' => 'active', 'paid_until' => now()->addDays(20)])->save();
    Cache::put('billing-cancelling-'.$this->owner->id, true, now()->addMinutes(15));

    $this->actingAs($this->owner)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('awaitingCancellation', true)->where('plan', 'plus')->where('status', 'active'));
    Queue::assertPushed(ReconcileNinjaAccount::class, 1);

    $this->subscription->forceFill(['status' => 'cancelled'])->save();
    $this->actingAs($this->owner)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('awaitingCancellation', false)->where('plan', 'plus')->where('status', 'cancelled')->whereNot('endsAt', null));
    expect(Cache::has('billing-cancelling-'.$this->owner->id))->toBeFalse();
});

it('shares the plan with the sidebar: Free can upgrade, Plus shows its status', function () {
    $this->withoutVite();
    $this->subscription->delete();

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('planStatus.plan', 'free')->where('planStatus.canUpgrade', true)->where('planStatus.endsAt', null));

    $this->subscription = NinjaSubscription::query()->create([
        'ninja_billing_account_id' => $this->account->id, 'reference' => 'AS-order-2', 'recurring_id' => 'recurring2',
        'interval' => 'monthly', 'plan_id' => 'plan_monthly', 'product_key' => 'AS-PLUS-M', 'amount' => 1000,
        'status' => 'active', 'paid_until' => now()->addDays(20),
    ]);
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('planStatus.plan', 'plus')->where('planStatus.status', 'active')->where('planStatus.canUpgrade', false)->whereNot('planStatus.endsAt', null));

    $this->subscription->forceFill(['status' => 'cancelled'])->save();
    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('planStatus.plan', 'plus')->where('planStatus.status', 'cancelled'));
});

it('does not offer an upgrade while checkout is closed', function () {
    $this->withoutVite();
    $this->subscription->delete();
    config(['billing.ninja.checkout_enabled' => false]);

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('planStatus.plan', 'free')->where('planStatus.canUpgrade', false));
});

it('uses a one-time server-issued handoff for the verified billing contact', function () {
    config([
        'billing.ninja.sso_enabled' => true,
        'billing.ninja.sso_app' => 'studio',
        'billing.ninja.sso_secret' => str_repeat('s', 48),
    ]);
    $code = str_repeat('c', 64);
    Http::fake(fn (Request $request) => $request->method() === 'POST'
        ? Http::response(['code' => $code], 201)
        : Http::response(['data' => [
            'id' => 'client1', 'settings' => ['currency_id' => '1'],
            'contacts' => [['id' => 'contact1', 'email' => $this->owner->email]],
        ]]));
    $this->actingAs($this->owner)->post(route('billing.portal'))->assertRedirect(route('billing.sso-handoff'));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://ninja.test/api/v1/arcane/billing-sso/studio'
        && $request->method() === 'POST'
        && $request->hasHeader('X-Arcane-Billing-SSO', str_repeat('s', 48))
        && $request['contact_id'] === 'contact1'
        && $request['client_id'] === 'client1'
        && $request['email_hash'] === hash('sha256', strtolower($this->owner->email)));
    $this->get(route('billing.sso-handoff'))->assertOk()
        ->assertSee('https://ninja.test/client/arcane/billing-sso/studio')
        ->assertSee($code)->assertDontSee(str_repeat('s', 48));
    $this->get(route('billing.sso-handoff'))->assertRedirect(route('billing.edit'));
});

it('does not fall back to a persistent link when an enabled SSO provider fails', function () {
    config([
        'billing.ninja.sso_enabled' => true,
        'billing.ninja.sso_secret' => str_repeat('s', 48),
    ]);
    Http::fake(fn (Request $request) => $request->method() === 'POST'
        ? Http::response([], 503)
        : Http::response(['data' => [
            'id' => 'client1', 'settings' => ['currency_id' => '1'],
            'contacts' => [['id' => 'contact1', 'email' => $this->owner->email, 'link' => 'https://ninja.test/legacy']],
        ]]));
    $this->actingAs($this->owner)->from(route('billing.edit'))
        ->post(route('billing.portal'))->assertRedirect(route('billing.edit'))
        ->assertSessionHasErrors(['billing' => 'Billing is temporarily unavailable. Please try again or contact support.']);
    $this->get(route('billing.sso-handoff'))->assertRedirect(route('billing.edit'));
});

it('does not issue a billing handoff for a different unlinked user', function () {
    config(['billing.ninja.sso_enabled' => true, 'billing.ninja.sso_secret' => str_repeat('s', 48)]);
    $this->actingAs(User::factory()->create())->post(route('billing.portal'))->assertNotFound();
    Http::assertNothingSent();
});

function fakeProvisioning(array $existing = []): void
{
    $plan = ['id' => 'plan_monthly', 'recurring_product_ids' => 'product1', 'frequency_id' => '5', 'currency_id' => '1',
        'registration_required' => true, 'purchase_page' => 'https://ninja.test/client/subscriptions/plan_monthly/purchase'];
    $client = null;
    Http::fake(function (Request $request) use ($existing, $plan, &$client) {
        $path = parse_url($request->url(), PHP_URL_PATH);
        if ($path === '/api/v1/clients' && $request->method() === 'POST') {
            $client = ['id' => 'client2', 'id_number' => $request['id_number'], 'settings' => ['currency_id' => '1'],
                'contacts' => [['id' => 'contact2', 'email' => $request['contacts'][0]['email']]]];

            return Http::response(['data' => $client]);
        }

        return match (true) {
            $path === '/api/v1/clients' => Http::response(['data' => $existing, 'meta' => ['pagination' => ['total_pages' => 1]]]),
            $path === '/api/v1/clients/client2' => Http::response(['data' => $client ?? $existing[0]]),
            $path === '/api/v1/subscriptions/plan_monthly' => Http::response(['data' => $plan]),
            $path === '/api/v1/products/product1' => Http::response(['data' => ['id' => 'product1', 'product_key' => 'AS-PLUS-M', 'price' => 20]]),
            default => Http::response(['data' => [], 'meta' => ['pagination' => ['total_pages' => 1]]]),
        };
    });
}

it('creates and links a billing client on a first purchase', function () {
    fakeProvisioning();
    $buyer = User::factory()->create();

    $this->actingAs($buyer)->get(route('billing.edit'))
        ->assertInertia(fn ($page) => $page->where('intervals', ['monthly']));
    $this->withHeader('X-Inertia', 'true')->post(route('billing.account-checkout'), ['interval' => 'monthly'])
        ->assertHeader('X-Inertia-Location', 'https://ninja.test/client/subscriptions/plan_monthly/purchase');

    $account = NinjaBillingAccount::query()->where('user_id', $buyer->id)->firstOrFail();
    expect($account->client_id)->toBe('client2')->and($account->contact_id)->toBe('contact2');
    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request['id_number'] === $account->reference && $request['contacts'][0]['email'] === $buyer->email);
});

it('never links or duplicates an existing client with the same email', function () {
    $buyer = User::factory()->create();
    fakeProvisioning([['id' => 'client9', 'id_number' => '', 'contacts' => [['id' => 'contact9', 'email' => strtoupper($buyer->email)]]]]);

    $this->actingAs($buyer)->post(route('billing.account-checkout'), ['interval' => 'monthly'])
        ->assertSessionHasErrors('billing');

    expect(InvoiceNinjaBilling::linked($buyer))->toBeFalse();
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
});

it('finishes linking a client left by an interrupted attempt', function () {
    $buyer = User::factory()->create();
    NinjaBillingAccount::query()->create(['user_id' => $buyer->id, 'reference' => 'AS-retry']);
    fakeProvisioning([['id' => 'client2', 'id_number' => 'AS-retry', 'settings' => ['currency_id' => '1'],
        'contacts' => [['id' => 'contact2', 'email' => $buyer->email]]]]);

    app(InvoiceNinjaBilling::class)->provision($buyer);

    expect(InvoiceNinjaBilling::linked($buyer))->toBeTrue();
    Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
});

it('lets an owner who never bought delete their account, but not a subscriber', function () {
    fakeProvisioning();
    $buyer = User::factory()->create();
    app(InvoiceNinjaBilling::class)->provision($buyer);

    $this->actingAs($this->owner)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password');
    $this->actingAs($buyer)->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors();

    expect(User::query()->whereKey($buyer->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($this->owner->id)->exists())->toBeTrue();
});
