<?php

use App\Analytics\Analytics;
use App\Models\User;
use App\Publishing\SiteSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['publishing.domain' => 'sites.example.test', 'publishing.renderer.node' => '', 'billing.prices' => []]);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Pottery Studio']);
    $this->site = $this->owner->sites()->sole();
    $this->page = $this->site->pages()->sole();
    $this->dashboard = fn (string $name, mixed $parameters) => rtrim((string) config('app.url'), '/')
        .route($name, $parameters, absolute: false);
    $this->actingAs($this->owner)->post(($this->dashboard)('publications.store', $this->site), [
        'subdomain' => 'pottery',
        'homepage' => $this->page->id,
        'source' => SiteSnapshot::fingerprint($this->site->fresh(), $this->site->pages()->oldest('id')->get()),
        'version' => $this->site->fresh()->publication_version,
    ])->assertSessionHasNoErrors();
    auth()->logout();
    $this->browser = ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0'];
    $this->visit = fn (array $headers = [], string $path = '/', array $server = []) => $this->flushHeaders()->withHeaders($headers + $this->browser)
        ->withServerVariables($server)->get('http://pottery.sites.example.test'.$path);
});

it('counts a page view without setting a cookie', function () {
    $response = ($this->visit)()->assertOk();

    expect($response->headers->getCookies())->toBeEmpty();
    $day = DB::table('analytics_days')->sole();
    expect([$day->site_id, $day->views, $day->visitors])->toBe([$this->site->id, 1, 1]);
    expect(DB::table('analytics_breakdowns')->where('kind', 'page')->sole()->value)->toBe('/');
});

it('counts a returning visitor once a day but every view', function () {
    ($this->visit)();
    ($this->visit)();
    ($this->visit)(['User-Agent' => 'Mozilla/5.0 (Macintosh) Safari/605.1'], '/', ['REMOTE_ADDR' => '203.0.113.9']);

    $day = DB::table('analytics_days')->sole();
    expect([$day->views, $day->visitors])->toBe([3, 2]);
});

it('stores only a hash of the visitor, never the address or browser', function () {
    ($this->visit)([], '/', ['REMOTE_ADDR' => '198.51.100.77']);

    $stored = json_encode(DB::table('analytics_visitors')->get()->all()).json_encode(DB::table('analytics_breakdowns')->get()->all());
    expect($stored)->not->toContain('198.51.100.77')->not->toContain('Firefox');
    expect(DB::table('analytics_visitors')->sole()->hash)->toHaveLength(32);
});

it('can read the visitor address from a configured proxy header', function () {
    config(['analytics.ip_header' => 'CF-Connecting-IP']);
    ($this->visit)(['CF-Connecting-IP' => '192.0.2.1']);
    ($this->visit)(['CF-Connecting-IP' => '192.0.2.2']);

    expect(DB::table('analytics_days')->sole()->visitors)->toBe(2);
});

it('ignores bots, link previews, prefetches, and requests without a browser', function () {
    foreach (['Googlebot/2.1 (+http://www.google.com/bot.html)', 'Mozilla/5.0 (compatible; bingbot/2.0)', 'facebookexternalhit/1.1', 'curl/8.5.0', 'HeadlessChrome/120'] as $agent) {
        ($this->visit)(['User-Agent' => $agent])->assertOk();
    }
    ($this->visit)(['Sec-Purpose' => 'prefetch'])->assertOk();
    $this->call('GET', 'http://pottery.sites.example.test/', [], [], [], ['HTTP_USER_AGENT' => ''])->assertOk();
    $this->call('HEAD', 'http://pottery.sites.example.test/', [], [], [], ['HTTP_USER_AGENT' => $this->browser['User-Agent']]);

    expect(DB::table('analytics_days')->count())->toBe(0);
});

it('does not count missing pages, robots, sitemap, or images', function () {
    ($this->visit)([], '/nope')->assertNotFound();
    ($this->visit)([], '/robots.txt')->assertOk();
    ($this->visit)([], '/sitemap.xml')->assertOk();

    expect(DB::table('analytics_days')->count())->toBe(0);
});

it('records the referring host only, and not the website itself', function () {
    ($this->visit)(['Referer' => 'https://www.Example.com/some/path?token=secret']);
    ($this->visit)(['Referer' => 'https://example.com/other']);
    ($this->visit)(['Referer' => 'http://pottery.sites.example.test/about']);
    ($this->visit)();

    $referrers = DB::table('analytics_breakdowns')->where('kind', 'referrer')->get();
    expect($referrers)->toHaveCount(1);
    expect([$referrers[0]->value, $referrers[0]->views])->toBe(['example.com', 2]);
    expect(json_encode(DB::table('analytics_breakdowns')->get()->all()))->not->toContain('secret');
});

it('caps the referrers one website can add in a day', function () {
    for ($i = 0; $i < 105; $i++) {
        DB::table('analytics_breakdowns')->insertOrIgnore(['site_id' => $this->site->id, 'day' => now('UTC')->toDateString(), 'kind' => 'referrer', 'value' => "r{$i}.example", 'views' => 1]);
    }
    ($this->visit)(['Referer' => 'https://brand-new.example/']);

    expect(DB::table('analytics_breakdowns')->where('value', 'other')->sole()->views)->toBe(1);
    expect(DB::table('analytics_breakdowns')->where('value', 'brand-new.example')->exists())->toBeFalse();
});

it('counts nothing when an operator turns it off', function () {
    config(['analytics.enabled' => false]);
    ($this->visit)()->assertOk();

    expect(DB::table('analytics_days')->count())->toBe(0);
});

it('still serves the page when counting fails', function () {
    Schema::drop('analytics_visitors');

    ($this->visit)()->assertOk();
});

it('shows the owner their counts', function () {
    ($this->visit)(['Referer' => 'https://example.com/']);
    ($this->visit)([], '/')->assertOk();

    $this->actingAs($this->owner)->get(($this->dashboard)('site-analytics.show', $this->site))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('sites/analytics')
            ->where('report.views', 2)->where('report.visitors', 1)->where('report.direct', 1)
            ->where('report.pages.0.value', '/')->where('report.referrers.0.value', 'example.com')
            ->where('range', 30)->has('report.days', 30));
});

it('limits Free to its history and offers Plus a year', function () {
    config(['cashier.secret' => 'fake-secret', 'cashier.webhook.secret' => 'fake-signing-secret', 'publishing.custom_domain_target' => 'customers.example.test', 'billing.prices' => ['monthly' => 'price_a'], 'analytics.free_days' => 30]);
    $show = fn (string $query = '') => $this->actingAs($this->owner)->get(($this->dashboard)('site-analytics.show', $this->site).$query);

    $show('?range=365')->assertInertia(fn (Assert $page) => $page->where('range', 30)->where('ranges', [7, 30])->has('report.days', 30));

    $this->site->forceFill(['custom_domains_enabled' => true])->save();
    $show('?range=365')->assertInertia(fn (Assert $page) => $page->where('range', 365)->where('ranges', [7, 30, 90, 365])->has('report.days', 365));
    $show('?range=12')->assertInertia(fn (Assert $page) => $page->where('range', 30));
});

it('fills days with no visits and leaves out days outside the range', function () {
    $old = now('UTC')->subDays(40)->toDateString();
    DB::table('analytics_days')->insert(['site_id' => $this->site->id, 'day' => $old, 'views' => 9, 'visitors' => 9]);
    DB::table('analytics_days')->insert(['site_id' => $this->site->id, 'day' => now('UTC')->subDays(2)->toDateString(), 'views' => 4, 'visitors' => 3]);

    $report = Analytics::report($this->site, 7);
    expect($report['days'])->toHaveCount(7);
    expect([$report['views'], $report['visitors']])->toBe([4, 3]);
});

it('keeps another account out of the analytics', function () {
    ($this->visit)();
    $other = User::factory()->create();

    $this->actingAs($other)->get(($this->dashboard)('site-analytics.show', $this->site))->assertNotFound();
    auth()->logout();
    $this->get(($this->dashboard)('site-analytics.show', $this->site))->assertRedirect();
});

it('does not mix one website with another', function () {
    ($this->visit)();
    $this->actingAs($this->owner)->post(($this->dashboard)('sites.store', []), ['name' => 'Second'])->assertRedirect()->assertSessionHasNoErrors();
    $second = $this->owner->sites()->where('name', 'Second')->sole();

    $this->actingAs($this->owner)->get(($this->dashboard)('site-analytics.show', $second))
        ->assertInertia(fn (Assert $page) => $page->where('report.views', 0));
});

it('removes old counts and earlier days of visitor hashes', function () {
    $site = $this->site->id;
    $keep = now('UTC')->subDays(10)->toDateString();
    $drop = now('UTC')->subDays(400)->toDateString();
    $yesterday = now('UTC')->subDay()->toDateString();
    foreach ([$keep, $drop] as $day) {
        DB::table('analytics_days')->insert(['site_id' => $site, 'day' => $day, 'views' => 1, 'visitors' => 1]);
        DB::table('analytics_breakdowns')->insert(['site_id' => $site, 'day' => $day, 'kind' => 'page', 'value' => '/', 'views' => 1]);
    }
    DB::table('analytics_visitors')->insert([['site_id' => $site, 'day' => $yesterday, 'hash' => str_repeat('a', 32)], ['site_id' => $site, 'day' => now('UTC')->toDateString(), 'hash' => str_repeat('b', 32)]]);

    $this->artisan('analytics:prune')->assertSuccessful();

    expect(DB::table('analytics_days')->pluck('day')->map(fn ($day) => substr((string) $day, 0, 10))->all())->toBe([$keep]);
    expect(DB::table('analytics_breakdowns')->count())->toBe(1);
    expect(DB::table('analytics_visitors')->pluck('hash')->all())->toBe([str_repeat('b', 32)]);
});

it('deletes counts with the website', function () {
    ($this->visit)();
    $this->site->delete();

    expect(DB::table('analytics_days')->count() + DB::table('analytics_breakdowns')->count() + DB::table('analytics_visitors')->count())->toBe(0);
});
