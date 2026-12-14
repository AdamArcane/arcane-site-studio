<?php

use App\Jobs\RemoveCustomHostname;
use App\Models\SiteDomain;
use App\Models\User;
use App\Publishing\Domains\DnsLookup;
use App\Publishing\PublishingHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.example.test',
    ]);
    // Public routes are registered at boot, before the test sets the configuration.
    require base_path('routes/published.php');
    app('router')->getRoutes()->refreshNameLookups();

    $this->dns = new class extends DnsLookup
    {
        public array $records = [];

        public array $ips = ['93.184.216.34'];

        public function txt(string $name): array
        {
            return $this->records[$name] ?? [];
        }

        public function addresses(string $name): array
        {
            return $this->ips;
        }
    };
    app()->instance(DnsLookup::class, $this->dns);

    $this->owner = User::factory()->create();
    $this->dashboard = rtrim((string) config('app.url'), '/');
    $this->path = fn (string $name, mixed $parameters = []) => $this->dashboard.route($name, $parameters, absolute: false);
    $this->actingAs($this->owner)->post(($this->path)('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
    $this->site->forceFill(['custom_domains_enabled' => true])->save();
    $home = $this->site->pages()->sole();
    $this->postJson(($this->path)('pages.publish', [$this->site, $home]), [
        'version' => 0, 'draft_version' => 1, 'subdomain' => 'studio-north',
        'homepage' => $home->id, 'homepage_version' => 1,
    ])->assertOk();

    $this->connect = fn (string $hostname = 'www.studio.test') => $this
        ->post(($this->path)('site-domain.store', $this->site), ['hostname' => $hostname]);
    $this->check = fn () => $this->post(($this->path)('site-domain.check', $this->site));
    // DNS is correct and the hostname reaches this application.
    $this->pointDns = function (): SiteDomain {
        $domain = SiteDomain::query()->where('site_id', $this->site->id)->sole();
        $this->dns->records["_arcane-verify.{$domain->hostname}"] = [$domain->token];
        Http::fake(["*{$domain->hostname}*/.well-known/arcane-domain" => Http::response($domain->token)]);

        return $domain;
    };
});

it('serves nothing on a domain until ownership and HTTPS are both confirmed', function () {
    ($this->connect)('  HTTPS://WWW.Studio.Test/contact ')->assertSessionHasNoErrors();
    expect($this->site->domain()->sole()->hostname)->toBe('www.studio.test');
    $this->get('http://www.studio.test/')->assertNotFound();

    ($this->check)();
    expect($this->site->domain()->sole()->status)->toBe(SiteDomain::PENDING);

    $domain = ($this->pointDns)();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('somewhere else')]);
    ($this->check)();
    expect($domain->refresh()->status)->toBe(SiteDomain::SECURING);
    $this->get('http://www.studio.test/')->assertNotFound();
    $this->get('http://www.studio.test/.well-known/arcane-domain')->assertOk()->assertSeeText($domain->token);
});

it('serves the website and its forms on a connected domain, with that canonical address', function () {
    ($this->connect)();
    ($this->pointDns)();
    ($this->check)()->assertSessionHasNoErrors();
    expect($this->site->domain()->sole()->status)->toBe(SiteDomain::ACTIVE);

    $canonical = 'http://www.studio.test'.(($port = parse_url($this->dashboard, PHP_URL_PORT)) ? ":{$port}" : '').'/';
    $this->get('http://www.studio.test/')->assertOk()->assertViewHas('canonical', $canonical);
    $this->get('http://studio-north.sites.example.test/')->assertOk()->assertViewHas('canonical', $canonical);
    $this->get('http://www.studio.test/missing')->assertNotFound();
    $this->get('http://other.test/')->assertNotFound();

    // The dashboard never answers on a public domain.
    $this->get('http://www.studio.test/settings/profile')->assertNotFound();
    $this->get('http://www.studio.test/login')->assertNotFound();
});

it('sends visitors back to the hosted address when custom domains are switched off', function () {
    ($this->connect)();
    ($this->pointDns)();
    ($this->check)();
    $this->site->forceFill(['custom_domains_enabled' => false])->save();

    $this->get('http://www.studio.test/about')->assertRedirectContains('studio-north.sites.example.test');
    ($this->check)()->assertNotFound();
});

it('refuses addresses the service uses and anything that is not a domain', function () {
    foreach (['localhost', '10.0.0.1', 'abc', 'x.sites.example.test', 'sites.example.test', 'customers.example.test'] as $hostname) {
        ($this->connect)($hostname)->assertSessionHasErrors('hostname');
    }
    expect(SiteDomain::query()->count())->toBe(0);
});

it('never requests a private address while checking a domain', function () {
    ($this->connect)();
    ($this->pointDns)();
    $this->dns->ips = ['127.0.0.1'];
    ($this->check)();

    Http::assertNothingSent();
    expect($this->site->domain()->sole()->status)->toBe(SiteDomain::SECURING);
});

it('gives a domain to whoever can prove control of its DNS now', function () {
    ($this->connect)();
    ($this->pointDns)();
    ($this->check)();

    $other = User::factory()->create();
    $this->actingAs($other)->post(($this->path)('sites.store'), ['name' => 'Other']);
    $site = $other->sites()->sole();
    $site->forceFill(['custom_domains_enabled' => true])->save();
    // Asking for the name alone takes nothing away.
    $this->post(($this->path)('site-domain.store', $site), ['hostname' => 'www.studio.test'])->assertSessionHasNoErrors();
    expect($this->site->domain()->sole()->status)->toBe(SiteDomain::ACTIVE);

    $this->dns->records['_arcane-verify.www.studio.test'] = [$site->domain()->sole()->token];
    $this->post(($this->path)('site-domain.check', $site));

    expect($this->site->domain()->sole()->status)->toBe(SiteDomain::PENDING)
        ->and($site->domain()->sole()->claimed_hostname)->toBe('www.studio.test');
});

it('keeps domain actions to the owner and to enabled websites', function () {
    ($this->connect)();
    $this->actingAs(User::factory()->create());
    ($this->connect)('a.studio.test')->assertNotFound();
    ($this->check)()->assertNotFound();
    $this->delete(($this->path)('site-domain.destroy', $this->site))->assertNotFound();

    $this->actingAs($this->owner);
    $this->site->forceFill(['custom_domains_enabled' => false])->save();
    $this->delete(($this->path)('site-domain.destroy', $this->site))->assertSessionHasNoErrors();
    ($this->connect)()->assertNotFound();
});

it('registers and removes the hostname at Cloudflare', function () {
    config([
        'publishing.custom_domain_provider' => 'cloudflare',
        'publishing.cloudflare' => ['token' => 'secret', 'zone' => 'zone1'],
    ]);
    ($this->connect)();
    $domain = $this->site->domain()->sole();
    $this->dns->records['_arcane-verify.www.studio.test'] = [$domain->token];
    Http::fake([
        'api.cloudflare.com/client/v4/zones/zone1/custom_hostnames?*' => Http::response(['result' => []]),
        'api.cloudflare.com/client/v4/zones/zone1/custom_hostnames/abc' => Http::response(['result' => ['status' => 'active', 'ssl' => ['status' => 'active']]]),
        'api.cloudflare.com/client/v4/zones/zone1/custom_hostnames' => Http::response(['result' => ['id' => 'abc']]),
        '*.well-known/arcane-domain' => Http::response($domain->token),
    ]);
    ($this->check)();
    expect($domain->refresh()->only('status', 'provider_id'))->toBe(['status' => SiteDomain::ACTIVE, 'provider_id' => 'abc']);

    Queue::fake();
    $this->delete(($this->path)('sites.destroy', $this->site));
    Queue::assertPushed(RemoveCustomHostname::class, fn ($job) => $job->providerId === 'abc');
    expect(SiteDomain::query()->count())->toBe(0);
});

it('releases hostnames when an account is deleted', function () {
    ($this->connect)();
    $this->site->domain()->sole()->forceFill(['provider_id' => 'abc'])->save();
    Queue::fake();

    $this->delete(($this->path)('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

    Queue::assertPushed(RemoveCustomHostname::class);
});

it('lets only admins switch custom domains on, and shows owners the section then', function () {
    $this->site->forceFill(['custom_domains_enabled' => false])->save();
    $url = ($this->path)('admin.websites.custom-domains', $this->site);
    $this->patch($url, ['enabled' => true])->assertNotFound();
    $this->get(($this->path)('publications.index', $this->site))
        ->assertInertia(fn (Assert $view) => $view->where('customDomain', null));

    $admin = User::factory()->withTwoFactor()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $this->actingAs($admin)->patch($url, ['enabled' => true])->assertRedirect();

    $this->actingAs($this->owner)->get(($this->path)('publications.index', $this->site))
        ->assertInertia(fn (Assert $view) => $view->where('customDomain.target', 'customers.example.test'));
});

it('never hands the CNAME target to a website as its subdomain', function () {
    config(['publishing.custom_domain_target' => 'customers.sites.example.test']);

    expect(PublishingHost::url('customers'))->toBeNull()
        ->and(PublishingHost::url('bakery'))->not->toBeNull();
});
