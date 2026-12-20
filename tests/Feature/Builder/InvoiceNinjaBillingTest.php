<?php

use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaApi;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Jobs\ReconcileNinjaSubscription;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'billing.provider' => 'invoice_ninja',
        'billing.ninja.url' => 'https://ninja.test',
        'billing.ninja.portal_url' => 'https://ninja.test',
        'billing.ninja.token' => 'test-token',
        'billing.ninja.webhook_token' => str_repeat('a', 48),
        'billing.ninja.checkout_enabled' => true,
        'billing.ninja.products' => ['monthly' => 'product_monthly'],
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
        'site_id' => $this->site->id,
        'ninja_billing_account_id' => $this->account->id,
        'reference' => 'AS-order',
        'recurring_id' => 'recurring1',
        'interval' => 'monthly',
        'product_key' => 'AS-PLUS-M',
        'amount' => 1000,
        'status' => 'pending',
    ]);
    $this->recurring = [
        'id' => 'recurring1', 'client_id' => 'client1',
        'po_number' => 'AS-order', 'number' => 'AS-order',
        'frequency_id' => '5', 'status_id' => '2',
        'is_deleted' => false,
    ];
    $this->invoice = [
        'id' => 'invoice1', 'client_id' => 'client1',
        'recurring_id' => 'recurring1', 'po_number' => 'AS-order',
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
    app(ReconcileNinjaSubscription::class, ['subscriptionId' => $this->subscription->id])->handle(app(InvoiceNinjaBilling::class));

    expect($this->site->fresh()->hasPlus())->toBeTrue()
        ->and($this->subscription->fresh()->sync_error)->not->toBeNull();
    config(['billing.ninja.token' => null, 'billing.ninja.checkout_enabled' => false]);
    expect(Billing::selling())->toBeTrue()
        ->and(Billing::prices())->toBe([]);
});

it('gives a previously paid renewal a bounded grace period but not a cancelled plan', function () {
    $this->subscription->forceFill(['paid_until' => now()->subDays(2), 'status' => 'past_due'])->save();
    expect($this->site->fresh()->hasPlus())->toBeTrue();
    $this->subscription->forceFill(['status' => 'cancelled'])->save();
    expect($this->site->fresh()->hasPlus())->toBeFalse();
    $this->subscription->forceFill(['status' => 'past_due', 'paid_until' => now()->subDays(8)])->save();
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('keeps a paid cancelled term but prevents grace on expiry', function () {
    ($this->fakeReads)([$this->invoice], array_replace($this->recurring, ['status_id' => '3']));
    app(InvoiceNinjaBilling::class)->cancel($this->subscription);
    expect($this->subscription->fresh()->cancelled_at)->not->toBeNull()
        ->and($this->site->fresh()->hasPlus())->toBeTrue();
    $this->subscription->forceFill(['paid_until' => now()->subDay()])->save();
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('requires webhook authentication and queues a read instead of trusting a payment payload', function () {
    Queue::fake();
    $url = route('invoice-ninja.webhook');
    $this->postJson($url, ['client_id' => 'client1', 'status_id' => '4'])->assertForbidden();
    Queue::assertNothingPushed();

    $this->postJson($url, ['client_id' => 'client1', 'status_id' => '4'], [
        'X-Arcane-Webhook-Token' => str_repeat('a', 48),
    ])->assertAccepted();
    Queue::assertPushed(ReconcileNinjaSubscription::class, fn ($job) => $job->subscriptionId === $this->subscription->id);
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});

it('does not expose other websites or allow another user to cancel them', function () {
    $other = User::factory()->create();
    $this->actingAs($other)->post(route('billing.cancel', $this->site))->assertNotFound();
});

it('refuses unsafe provider redirects', function () {
    expect(fn () => app(InvoiceNinjaApi::class)->portalLink('https://ninja.test.evil.test/invoice/1'))
        ->toThrow(InvoiceNinjaException::class);
    expect(app(InvoiceNinjaApi::class)->portalLink('https://ninja.test/invoice/1'))
        ->toBe('https://ninja.test/invoice/1');
});

it('blocks a new order on legacy Stripe accounts', function () {
    $this->owner->forceFill(['stripe_id' => 'cus_legacy'])->save();
    expect(fn () => app(InvoiceNinjaBilling::class)->checkout($this->site, 'product_monthly'))
        ->toThrow(InvoiceNinjaException::class);
    Http::assertNothingSent();
});

it('uses the same verified invitation instead of buying the pending website twice', function () {
    $unpaid = array_replace($this->invoice, [
        'status_id' => '2', 'balance' => 10, 'paid_to_date' => 0,
        'invitations' => [['client_contact_id' => 'contact1', 'link' => 'https://ninja.test/invoice/1']],
    ]);
    Http::fake(function (Request $request) use ($unpaid) {
        $url = $request->url();
        expect($request->method())->toBe('GET');

        return match (true) {
            str_contains($url, '/clients/client1') => Http::response(['data' => [
                'id' => 'client1', 'settings' => ['currency_id' => '1'],
                'contacts' => [['id' => 'contact1', 'email' => $this->owner->email]],
            ]]),
            str_contains($url, '/products/product_monthly') => Http::response(['data' => ['id' => 'product_monthly', 'product_key' => 'AS-PLUS-M', 'cost' => 10]]),
            str_contains($url, '/recurring_invoices/') => Http::response(['data' => $this->recurring]),
            default => Http::response(['data' => [$unpaid], 'meta' => ['pagination' => ['total_pages' => 1]]]),
        };
    });
    $billing = app(InvoiceNinjaBilling::class);
    expect($billing->checkout($this->site, 'product_monthly'))->toBe('https://ninja.test/invoice/1')
        ->and($billing->checkout($this->site, 'product_monthly'))->toBe('https://ninja.test/invoice/1')
        ->and(NinjaSubscription::query()->count())->toBe(1)
        ->and($this->site->fresh()->hasPlus())->toBeFalse();
});


it('does not erase confirmed coverage when an earlier invoice is missing from a list response', function () {
    $this->subscription->forceFill([
        'paid_invoice_id' => 'invoice1', 'paid_until' => now()->addDays(20), 'status' => 'active',
    ])->save();
    Http::fake(fn (Request $request) => match (true) {
        str_contains($request->url(), '/recurring_invoices/') => Http::response(['data' => $this->recurring]),
        str_contains($request->url(), '/invoices/invoice1') => Http::response([], 503),
        default => Http::response(['data' => [], 'meta' => ['pagination' => ['total_pages' => 1]]]),
    });
    (new ReconcileNinjaSubscription($this->subscription->id))->handle(app(InvoiceNinjaBilling::class));
    expect($this->site->fresh()->hasPlus())->toBeTrue()
        ->and($this->subscription->fresh()->sync_error)->not->toBeNull();
});

it('revokes coverage when the provider confirms a full reversal', function () {
    Http::fake(function (Request $request) {
        return str_contains($request->url(), '/recurring_invoices/')
            ? Http::response(['data' => $this->recurring])
            : Http::response(['data' => [$this->invoice], 'meta' => ['pagination' => ['total_pages' => 1]]]);
    });
    $billing = app(InvoiceNinjaBilling::class);
    $billing->reconcile($this->subscription);
    expect($this->site->fresh()->hasPlus())->toBeTrue();
    $this->invoice = array_replace($this->invoice, ['status_id' => '6', 'paid_to_date' => 0]);
    $billing->reconcile($this->subscription->fresh());
    expect($this->site->fresh()->hasPlus())->toBeFalse();
});


it('creates one site-specific opt-in recurring invoice before granting access', function () {
    $this->subscription->delete();
    $remote = null;
    $initial = null;
    Http::fake(function (Request $request) use (&$remote, &$initial) {
        $url = $request->url();
        if (str_contains($url, '/clients/client1')) {
            return Http::response(['data' => [
                'id' => 'client1', 'settings' => ['currency_id' => '1'],
                'contacts' => [['id' => 'contact1', 'email' => $this->owner->email]],
            ]]);
        }
        if (str_contains($url, '/products/product_monthly')) {
            return Http::response(['data' => ['id' => 'product_monthly', 'product_key' => 'AS-PLUS-M', 'cost' => 10]]);
        }
        if (str_contains($url, '/recurring_invoices') && $request->method() === 'POST') {
            expect($remote)->toBeNull()
                ->and($request['auto_bill'])->toBe('optin')
                ->and($request['frequency_id'])->toBe(5)
                ->and($request['client_id'])->toBe('client1');
            $remote = $this->recurring + ['auto_bill' => 'optin', 'auto_bill_enabled' => false];
            $remote['number'] = $request['number'];
            $remote['po_number'] = $request['po_number'];
            $remote['status_id'] = '1';

            return Http::response(['data' => $remote]);
        }
        if (str_contains($url, '/recurring_invoices/recurring1') && $request->method() === 'PUT') {
            expect($initial)->toBeNull();
            $remote['status_id'] = '2';
            $initial = array_replace($this->invoice, [
                'po_number' => $remote['po_number'], 'status_id' => '2',
                'balance' => 10, 'paid_to_date' => 0,
                'invitations' => [['client_contact_id' => 'contact1', 'link' => 'https://ninja.test/invoice/1']],
            ]);

            return Http::response(['data' => $remote]);
        }
        if (str_contains($url, '/recurring_invoices/recurring1')) {
            return Http::response(['data' => $remote]);
        }

        return Http::response([
            'data' => str_contains($url, '/recurring_invoices') || $initial === null ? [] : [$initial],
            'meta' => ['pagination' => ['total_pages' => 1]],
        ]);
    });

    $billing = app(InvoiceNinjaBilling::class);
    expect($billing->checkout($this->site, 'product_monthly'))->toBe('https://ninja.test/invoice/1')
        ->and($billing->checkout($this->site, 'product_monthly'))->toBe('https://ninja.test/invoice/1')
        ->and(NinjaSubscription::query()->count())->toBe(1)
        ->and($this->site->fresh()->hasPlus())->toBeFalse();
    expect($remote['number'])->toBe(NinjaSubscription::query()->sole()->reference);
});
