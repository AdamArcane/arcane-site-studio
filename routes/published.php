<?php

use App\Http\Controllers\PublishedContactController;
use App\Http\Controllers\PublishedSiteController;
use App\Publishing\PublishingHost;
use Illuminate\Support\Facades\Route;

$domain = PublishingHost::domain();

if ($domain !== null) {
    Route::domain('{subdomain}.'.$domain)->where(['subdomain' => PublishingHost::routeLabel($domain)])->group(function () {
        Route::get('/', [PublishedSiteController::class, 'home'])->name('published.home');
        Route::get('_media/{image}', [PublishedSiteController::class, 'image'])->whereUuid('image')->name('published.image');
        Route::post('_contact/{slug}', [PublishedContactController::class, 'store'])
            ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
            ->middleware('throttle:published-contact')->name('published.contact');
        Route::get('{slug}', [PublishedSiteController::class, 'page'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('published.page');
    });
}
