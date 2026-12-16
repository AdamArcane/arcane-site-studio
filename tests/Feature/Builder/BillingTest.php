<?php

use App\Models\SiteDomain;
use App\Models\User;
use App\Publishing\PublicAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Cashier\Subscription;
use Stripe\Exception\ApiConnectionException;
use Stripe\StripeClient;
use Stripe\Util\Util;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
        'cashier.secret' => 'fake-secret',
        'cashier.webhook.secret' => 'fake-signing-secret',
        'billing.prices' => ['monthly' => 'price_month', 'yearly' => 'price_year'],
    ]);
    require base_path('routes/published.php');
    app('router')->getRoutes()->refreshNameLookups();

    // Stands in for Stripe: records each call and answers from canned objects.
    $this->stripe = new class extends StripeClient
    {
        public array $calls = [];

        public array $found = [];

        public array $open = [];

        public bool $down = false;

        public function __construct()
        {
            parent::__construct(['api_key' => 'fake-secret']);
        }

        public function request($method, $path, $params, $opts)
        {
            if ($this->down) {
                throw new ApiConnectionException('Stripe is unreachable.');
            }
            $this->calls[] = ["{$method} {$path}", $params ?? []];
            $list = fn (array $data) => ['object' => 'list', 'data' => $data, 'has_more' => false];

            return Util::convertToStripeObject(match (true) {
                str_starts_with($path, '/v1/customers') => ['id' => 'cus_owner', 'object' => 'customer'],
                str_starts_with($path, '/v1/prices/') => ['object' => 'price', 'currency' => 'usd',
                    'unit_amount' => str_ends_with($path, 'month') ? 1000 : 9600],
                $method === 'get' && $path === '/v1/subscriptions' => $list($this->found),
                str_starts_with($path, '/v1/subscriptions/') => ['object' => 'subscription', 'status' => 'canceled'],
                $method === 'get' && $path === '/v1/checkout/sessions' => $list($this->open),
                str_ends_with($path, '/expire') => ['object' => 'checkout.session'],
                $path === '/v1/checkout/sessions' => ['object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/pay'],
                $path === '/v1/billing_portal/sessions' => ['object' => 'billing_portal.session', 'url' => 'https://billing.stripe.test/portal'],
            }, []);
        }

        /** @return list<array<mixed>> */
        public function sent(string $call): array
        {
            return array_values(array_map(fn (array $made) => $made[1], array_filter($this->calls, fn (array $made) => $made[0] === $call)));
        }
    };
    app()->bind(StripeClient::class, fn () => $this->stripe);

    $this->owner = User::factory()->create();
    $this->dashboard = rtrim((string) config('app.url'), '/');
    $this->path = fn (string $name, mixed $parameters = []) => $this->dashboard.route($name, $parameters, absolute: false);
    // A real request loads the account afresh, so the next one here must too.
    $this->as = fn (User $user) => $this->actingAs($user->fresh());
    ($this->as)($this->owner)->post(($this->path)('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();

    $this->buy = fn (string $interval = 'monthly') => ($this->as)($this->owner)
        ->post(($this->path)('billing.checkout', $this->site), ['interval' => $interval]);

    $this->event = function (string $type, array $subscription = [], ?string $secret = null) {
        $payload = (string) json_encode(['type' => $type, 'data' => ['object' => $subscription + [
            'id' => 'sub_1', 'customer' => 'cus_owner', 'status' => 'active',
            'metadata' => ['type' => "site-{$this->site->id}"],
            'items' => ['data' => [['id' => 'si_1', 'quantity' => 1, 'price' => ['id' => 'price_month', 'product' => 'prod_plus']]]],
        ]]]);
        $time = time();
        $signature = hash_hmac('sha256', "{$time}.{$payload}", $secret ?? 'fake-signing-secret');

        return $this->call('POST', ($this->path)('cashier.webhook'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
        ], content: $payload);
    };
    /** The owner has paid and Stripe has said so. */
    $this->subscribe = function (): void {
        $this->owner->forceFill(['stripe_id' => 'cus_owner'])->save();
        ($this->event)('customer.subscription.created')->assertOk();
    };
    $this->allowed = fn () => $this->site->fresh()->customDomainsAllowed();
});

it('stays out of the way until Stripe and a price are configured', function (string $missing) {
    config([$missing => $missing === 'billing.prices' ? [] : null]);

    ($this->as)($this->owner)->get(($this->path)('billing.edit'))->assertNotFound();
    ($this->buy)()->assertNotFound();
    ($this->as)($this->owner)->get(($this->path)('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('billing', false));
    expect($this->stripe->calls)->toBe([]);
})->with(['cashier.secret', 'cashier.webhook.secret', 'billing.prices', 'publishing.custom_domain_target']);

it('lists only the owner’s websites with prices read from Stripe', function () {
    ($this->as)(User::factory()->create())->post(($this->path)('sites.store'), ['name' => 'Someone else']);

    ($this->as)($this->owner)->get(($this->path)('billing.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/billing', false)
        ->where('billing', true)
        ->where('canManage', false)
        ->where('prices.monthly', ['amount' => 1000, 'currency' => 'usd'])
        ->where('prices.yearly.amount', 9600)
        ->has('websites', 1)
        ->where('websites.0.name', 'Studio North')
        ->where('websites.0.included', false)
        ->where('websites.0.subscription', null));
});

it('sends the owner to Stripe Checkout for one website', function () {
    ($this->buy)('yearly')->assertRedirect('https://checkout.stripe.test/pay');

    $sent = $this->stripe->sent('post /v1/checkout/sessions')[0];
    expect($sent['mode'])->toBe('subscription')
        ->and($sent['line_items'])->toBe([['price' => 'price_year', 'quantity' => 1]])
        ->and($sent['customer'])->toBe('cus_owner')
        ->and($sent['subscription_data']['metadata']['type'])->toBe("site-{$this->site->id}")
        ->and($sent['subscription_data']['description'])->toBe('Website: Studio North')
        ->and($sent['metadata']['site'])->toBe("site-{$this->site->id}")
        ->and($sent)->not->toHaveKey('payment_method_types');
    // Paying has not happened yet.
    expect(($this->allowed)())->toBeFalse();
});

it('keeps billing to the website’s owner', function () {
    ($this->subscribe)();
    $stranger = User::factory()->create();

    ($this->as)($stranger)->post(($this->path)('billing.checkout', $this->site), ['interval' => 'monthly'])->assertNotFound();
    ($this->as)($stranger)->post(($this->path)('billing.portal'))->assertNotFound();
    ($this->as)($stranger)->get(($this->path)('billing.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('websites', 0)->where('canManage', false));
    expect($this->stripe->sent('post /v1/checkout/sessions'))->toBe([]);
});

it('shows what AI is left for each website', function () {
    ($this->as)($this->owner)->get(($this->path)('billing.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('websites.0.usage.message.plan', 'free')
        ->where('websites.0.usage.message.remaining', config('billing.ai.free.message'))
        ->where('websites.0.usage.rewrite.limit', config('billing.ai.free.rewrite'))
        ->has('websites.0.usage.edit')
        ->has('websites.0.usage.generation'));
});

it('does not sell the same website twice', function () {
    // Stripe knows about a payment whose webhook has not arrived.
    $this->stripe->found = [['id' => 'sub_1', 'object' => 'subscription', 'status' => 'active',
        'metadata' => ['type' => "site-{$this->site->id}"]]];

    ($this->buy)()->assertSessionHasErrors('billing');
    ($this->subscribe)();
    ($this->buy)()->assertSessionHasErrors('billing');

    expect($this->stripe->sent('post /v1/checkout/sessions'))->toBe([]);
});

it('closes an older checkout tab before opening another', function () {
    $this->stripe->open = [
        ['id' => 'cs_same', 'object' => 'checkout.session', 'metadata' => ['site' => "site-{$this->site->id}"]],
        ['id' => 'cs_other', 'object' => 'checkout.session', 'metadata' => ['site' => 'site-999']],
    ];

    ($this->buy)()->assertRedirect();

    expect($this->stripe->sent('post /v1/checkout/sessions/cs_same/expire'))->toHaveCount(1)
        ->and($this->stripe->sent('post /v1/checkout/sessions/cs_other/expire'))->toBe([]);
});

it('refuses to sell Plus for a suspended website', function () {
    $this->site->forceFill(['suspended_at' => now()])->save();

    ($this->buy)()->assertForbidden();
});

it('says so when Stripe cannot be reached', function () {
    $this->stripe->down = true;

    ($this->buy)()->assertSessionHasErrors('billing');
    ($this->as)($this->owner)->get(($this->path)('billing.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('prices', [])->has('websites', 1));
});

it('only believes events signed by Stripe', function () {
    $this->owner->forceFill(['stripe_id' => 'cus_owner'])->save();

    ($this->event)('customer.subscription.created', secret: 'guessed')->assertForbidden();
    config(['cashier.webhook.secret' => null]);
    ($this->event)('customer.subscription.created')->assertNotFound();

    expect(Subscription::count())->toBe(0);
});

it('turns a custom domain on when paid and back to the hosted address when it ends', function () {
    $home = $this->site->pages()->sole();
    ($this->as)($this->owner)->postJson(($this->path)('pages.publish', [$this->site, $home]), [
        'version' => 0, 'draft_version' => 1, 'subdomain' => 'studio-north',
        'homepage' => $home->id, 'homepage_version' => 1,
    ])->assertOk();
    $connect = fn () => ($this->as)($this->owner)
        ->post(($this->path)('site-domain.store', $this->site), ['hostname' => 'www.studio.test']);
    $connect()->assertNotFound();

    ($this->subscribe)();
    $connect()->assertSessionHasNoErrors();
    $this->site->domain()->sole()->forceFill(['status' => SiteDomain::ACTIVE, 'claimed_hostname' => 'www.studio.test'])->save();
    $this->get('http://www.studio.test/')->assertOk();
    expect(PublicAddress::for($this->site->fresh()))->toContain('www.studio.test');

    // Cancelled at the end of the paid month: nothing changes until then.
    ($this->event)('customer.subscription.updated', ['cancel_at' => now()->addDays(20)->timestamp])->assertOk();
    $this->get('http://www.studio.test/')->assertOk();
    ($this->as)($this->owner)->get(($this->path)('billing.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('websites.0.subscription.endsAt', fn ($value) => $value !== null));

    $this->travel(21)->days();
    $this->get('http://www.studio.test/')->assertRedirectContains('studio-north.sites.example.test');
    expect(PublicAddress::for($this->site->fresh()))->toContain('studio-north.sites.example.test')
        ->and($this->site->domain()->exists())->toBeTrue();
});

it('keeps Plus while Stripe retries a payment and drops it once Stripe gives up', function () {
    ($this->subscribe)();

    ($this->event)('customer.subscription.updated', ['status' => 'past_due'])->assertOk();
    expect(($this->allowed)())->toBeTrue();
    ($this->as)($this->owner)->get(($this->path)('billing.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('websites.0.subscription.pastDue', true));

    ($this->event)('customer.subscription.updated', ['status' => 'unpaid'])->assertOk();
    expect(($this->allowed)())->toBeFalse();
});

it('keeps paid websites on their domain if the keys are removed', function () {
    ($this->subscribe)();
    config(['cashier.secret' => null]);

    expect(($this->allowed)())->toBeTrue();
});

it('opens the Stripe billing portal for a paying owner', function () {
    ($this->subscribe)();

    ($this->as)($this->owner)->post(($this->path)('billing.portal'))->assertRedirect('https://billing.stripe.test/portal');
    expect($this->stripe->sent('post /v1/billing_portal/sessions')[0])->not->toHaveKey('configuration');

    config(['billing.portal_configuration' => 'bpc_sites']);
    ($this->as)($this->owner)->post(($this->path)('billing.portal'))->assertRedirect();
    expect($this->stripe->sent('post /v1/billing_portal/sessions')[1]['configuration'])->toBe('bpc_sites');
});

it('stops charging when a website is deleted', function () {
    ($this->subscribe)();

    ($this->as)($this->owner)->delete(($this->path)('sites.destroy', $this->site))->assertRedirect();

    expect($this->stripe->sent('delete /v1/subscriptions/sub_1'))->toHaveCount(1)
        ->and(Subscription::sole()->stripe_status)->toBe('canceled')
        ->and($this->owner->sites()->count())->toBe(0);
});

it('keeps the website when Stripe cannot cancel its subscription', function () {
    ($this->subscribe)();
    $this->stripe->down = true;

    ($this->as)($this->owner)->delete(($this->path)('sites.destroy', $this->site));
    ($this->as)($this->owner)->delete(($this->path)('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password');

    expect($this->owner->sites()->count())->toBe(1)
        ->and(User::query()->whereKey($this->owner->id)->exists())->toBeTrue()
        ->and(($this->allowed)())->toBeTrue();
});

it('stops charging when an account is deleted', function () {
    ($this->subscribe)();

    ($this->as)($this->owner)->delete(($this->path)('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    expect($this->stripe->sent('delete /v1/subscriptions/sub_1'))->toHaveCount(1)
        ->and(Subscription::count())->toBe(0)
        ->and(User::query()->whereKey($this->owner->id)->exists())->toBeFalse();
});

it('shows operators which websites pay', function () {
    ($this->subscribe)();
    $admin = User::factory()->withTwoFactor()->create();
    $admin->forceFill(['is_admin' => true])->save();

    ($this->as)($admin)->get(($this->path)('admin.websites'))->assertInertia(fn (Assert $page) => $page
        ->where('websites.data.0.paid', true)
        ->where('websites.data.0.custom_domains', false));
});

it('suggests Plus only for a website that can still be upgraded', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'Studio']);
    $upgrade = fn (bool $expected) => $this->actingAs($owner->fresh())->get(route('sites.settings', $site))
        ->assertInertia(fn (Assert $page) => $page->where('sitePublication.upgrade', $expected));

    $upgrade(true);

    $site->forceFill(['suspended_at' => now()])->save();
    $upgrade(false);

    $site->forceFill(['suspended_at' => null, 'custom_domains_enabled' => true])->save();
    $upgrade(false);

    $site->forceFill(['custom_domains_enabled' => false])->save();
    config(['billing.prices' => []]);
    $upgrade(false);
});
