<?php

use App\Http\Controllers\PublishedContactController;
use App\Http\Controllers\PublishedSiteController;
use App\Publishing\CustomDomains;
use App\Publishing\Domains\DomainCheck;
use App\Publishing\PublishingHost;
use Illuminate\Support\Facades\Route;

$domain = PublishingHost::domain();

$website = function (string $name): void {
    Route::get('/', [PublishedSiteController::class, 'home'])->name("{$name}home");
    Route::get('robots.txt', [PublishedSiteController::class, 'robots'])->name("{$name}robots");
    Route::get('sitemap.xml', [PublishedSiteController::class, 'sitemap'])->name("{$name}sitemap");
    Route::get('_media/{image}', [PublishedSiteController::class, 'image'])->whereUuid('image')->name("{$name}image");
    Route::post('_contact/{slug}', [PublishedContactController::class, 'store'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->middleware('throttle:published-contact')->name("{$name}contact");
    Route::get('{slug}', [PublishedSiteController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name("{$name}page");
};

if ($domain !== null) {
    Route::domain('{subdomain}.'.$domain)->where(['subdomain' => PublishingHost::routeLabel($domain)])
        ->group(fn () => $website('published.'));

    if (CustomDomains::enabled()) {
        // Any host that is neither the dashboard nor part of the publishing domain.
        $reserved = '(?:'.preg_quote(PublishingHost::dashboard()).'|(?:[a-z0-9-]+\.)*'.preg_quote($domain).')';

        // Cached routes match "host./path" as one string, so "$" alone would never end the host.
        Route::domain('{host}')->where(['host' => '(?!'.$reserved.'(?:\./|$))[a-z0-9.-]+'])->group(function () use ($website): void {
            Route::get(DomainCheck::PATH, [PublishedSiteController::class, 'domainCheck'])->name('published.custom.check');
            $website('published.custom.');
        });
    }
}
