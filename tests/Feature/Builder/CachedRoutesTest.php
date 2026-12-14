<?php

use App\Publishing\PublishingHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;

uses(RefreshDatabase::class);

// Production caches routes, which matches the host and path together, and serves
// the dashboard from a subdomain of the publishing domain.
it('keeps the dashboard reachable with custom domains and cached routes', function () {
    config([
        'app.url' => 'https://studio.sites.example.test',
        'publishing.domain' => 'sites.example.test',
        'publishing.custom_domain_target' => 'customers.sites.example.test',
    ]);
    $router = app('router');
    $dashboard = $router->getRoutes();
    $router->setRoutes(new RouteCollection);
    require base_path('routes/published.php');
    foreach ($dashboard as $route) {
        if (! str_starts_with((string) $route->getName(), 'published.')) {
            $router->getRoutes()->add($route);
        }
    }
    $router->setCompiledRoutes($router->getRoutes()->compile());

    $match = fn (string $url) => $router->getRoutes()->match(Request::create($url))->getName();

    expect(PublishingHost::dashboard())->toBe('studio.sites.example.test')
        ->and($match('https://studio.sites.example.test/login'))->toBe('login')
        ->and($match('https://studio.sites.example.test/dashboard'))->toBe('dashboard')
        ->and($match('https://shop.sites.example.test/about'))->toBe('published.page')
        ->and($match('https://www.customer.test/'))->toBe('published.custom.home')
        ->and($match('https://www.customer.test/login'))->toBe('published.custom.page')
        // A customer's name may merely start like one of ours.
        ->and($match('https://sites.example.test.customer.test/about'))->toBe('published.custom.page');
});
