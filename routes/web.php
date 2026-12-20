<?php

use App\Http\Controllers\AssistantController;
use App\Http\Controllers\ContactInboxController;
use App\Http\Controllers\ContactNotificationController;
use App\Http\Controllers\FieldRewriteController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PageEditController;
use App\Http\Controllers\PageGenerationController;
use App\Http\Controllers\SampleImageController;
use App\Http\Controllers\SiteAnalyticsController;
use App\Http\Controllers\SiteChromeController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteCssController;
use App\Http\Controllers\SiteDomainController;
use App\Http\Controllers\SiteImageController;
use App\Http\Controllers\SitePublicationController;
use App\Http\Controllers\SiteSeoController;
use App\Http\Controllers\SiteSetupController;
use App\Http\Controllers\SiteThemeController;
use App\Http\Controllers\StockImageController;
use App\Http\Middleware\EnsureSiteNotArchived;
use Illuminate\Support\Facades\Route;

Route::withoutMiddleware('web')->group(__DIR__.'/published.php');
Route::withoutMiddleware('web')->group(__DIR__.'/stripe.php');
Route::withoutMiddleware('web')->group(__DIR__.'/invoice-ninja.php');

Route::inertia('/', 'welcome', ['sourceUrl' => config('app.source_url')])->name('home');
Route::get('terms', [LegalController::class, 'show'])->defaults('document', 'terms')->name('terms');
Route::get('privacy', [LegalController::class, 'show'])->defaults('document', 'privacy')->name('privacy');

// Open to whoever holds the signed link, who may have no account.
Route::middleware(['signed', 'throttle:12,1'])->group(function () {
    Route::get('contact-notifications/{site}/{hash}', [ContactNotificationController::class, 'show'])->name('contact-notifications.confirm');
    Route::post('contact-notifications/{site}/{hash}', [ContactNotificationController::class, 'confirm']);
});

Route::middleware(['auth', 'verified', EnsureSiteNotArchived::class])->scopeBindings()->group(function () {
    Route::get('dashboard', [SiteController::class, 'index'])->name('dashboard');
    Route::resource('sites', SiteController::class)->only(['store', 'show', 'update', 'destroy']);
    Route::put('sites/{site}/archive', [SiteController::class, 'archive'])->name('sites.archive');
    Route::get('sites/{site}/settings', [SiteController::class, 'settings'])->name('sites.settings');
    Route::get('sites/{site}/setup', [SiteSetupController::class, 'show'])->name('site-setup.show');
    Route::post('sites/{site}/setup', [SiteSetupController::class, 'store'])->middleware('throttle:10,1')->name('site-setup.store');

    Route::get('sites/{site}/publishing', [SitePublicationController::class, 'index'])->name('publications.index');
    Route::post('sites/{site}/publishing', [SitePublicationController::class, 'store'])->name('publications.store');
    Route::post('sites/{site}/publishing/settings', [SitePublicationController::class, 'publishSettings'])->name('publications.settings');
    Route::delete('sites/{site}/publishing', [SitePublicationController::class, 'destroy'])->name('publications.destroy');
    Route::post('sites/{site}/domain', [SiteDomainController::class, 'store'])->name('site-domain.store');
    Route::post('sites/{site}/domain/check', [SiteDomainController::class, 'check'])->middleware('throttle:10,1')->name('site-domain.check');
    Route::delete('sites/{site}/domain', [SiteDomainController::class, 'destroy'])->name('site-domain.destroy');
    Route::post('sites/{site}/publishing/{publication}/restore', [SitePublicationController::class, 'restore'])->name('publications.restore');

    Route::get('sites/{site}/contact-inbox', [ContactInboxController::class, 'index'])->name('contact-inbox.index');
    Route::put('sites/{site}/contact-notifications', [ContactNotificationController::class, 'update'])->middleware('throttle:10,1')->name('contact-notifications.update');
    Route::delete('sites/{site}/contact-inbox/{contactSubmission}', [ContactInboxController::class, 'destroy'])->name('contact-inbox.destroy');

    Route::get('sites/{site}/header-footer', [SiteChromeController::class, 'edit'])->name('site-chrome.edit');
    Route::put('sites/{site}/header-footer', [SiteChromeController::class, 'update'])->name('site-chrome.update');

    Route::get('sites/{site}/analytics', [SiteAnalyticsController::class, 'show'])->name('site-analytics.show');

    Route::get('sites/{site}/search-and-sharing', [SiteSeoController::class, 'edit'])->name('site-seo.edit');
    Route::put('sites/{site}/search-and-sharing', [SiteSeoController::class, 'update'])->name('site-seo.update');

    Route::get('sites/{site}/custom-css', [SiteCssController::class, 'edit'])->name('site-css.edit');
    Route::put('sites/{site}/custom-css', [SiteCssController::class, 'update'])->name('site-css.update');
    Route::get('sites/{site}/custom-css/preview/{page}', [SiteCssController::class, 'preview'])->name('site-css.preview');
    Route::get('sites/{site}/theme', [SiteThemeController::class, 'edit'])->name('site-theme.edit');
    Route::put('sites/{site}/theme', [SiteThemeController::class, 'update'])->name('site-theme.update');
    Route::get('sites/{site}/sample-images/{style}', [SampleImageController::class, 'show'])->name('sample-images.show');
    Route::post('sites/{site}/sample-images', [SampleImageController::class, 'store'])->middleware('throttle:30,1')->name('sample-images.store');
    Route::get('sites/{site}/stock-images', [StockImageController::class, 'index'])->middleware('throttle:60,1')->name('stock-images.index');
    Route::post('sites/{site}/stock-images', [StockImageController::class, 'store'])->middleware('throttle:30,1')->name('stock-images.store');
    Route::get('sites/{site}/media', [SiteImageController::class, 'index'])->name('site-media.index');
    Route::post('sites/{site}/media', [SiteImageController::class, 'store'])->name('site-media.store');
    Route::get('sites/{site}/media/{image}', [SiteImageController::class, 'show'])->name('site-media.show');
    Route::patch('sites/{site}/media/{image}', [SiteImageController::class, 'update'])->name('site-media.update');
    Route::delete('sites/{site}/media/{image}', [SiteImageController::class, 'destroy'])->name('site-media.destroy');

    Route::resource('sites.pages', PageController::class)
        ->only(['store', 'edit', 'update'])
        ->names('pages');
    Route::delete('sites/{site}/pages/{page}', [PageController::class, 'destroy'])->withTrashed()->name('pages.destroy');
    Route::put('sites/{site}/pages/{page}/archive', [PageController::class, 'archive'])->withTrashed()->name('pages.archive');
    Route::put('sites/{site}/pages/{page}/draft', [PageController::class, 'saveDraft'])->name('pages.draft');
    Route::put('sites/{site}/pages/{page}/homepage', [PageController::class, 'setHomepage'])->name('pages.homepage');
    Route::post('sites/{site}/pages/{page}/publish', [SitePublicationController::class, 'publishPage'])->name('pages.publish');
    Route::get('sites/{site}/pages/{page}/revisions', [PageController::class, 'revisions'])->name('pages.revisions');
    Route::get('sites/{site}/pages/{page}/preview', [PageController::class, 'preview'])->name('pages.preview');
    Route::get('sites/{site}/pages/{page}/checks', [PageController::class, 'checks'])->name('pages.checks');

    Route::prefix('sites/{site}/pages/{page}/assistant')->name('assistant.')->group(function () {
        Route::get('/', [AssistantController::class, 'index'])->name('index');
        Route::post('/', [AssistantController::class, 'store'])->middleware('throttle:20,5')->name('store');
        Route::patch('{assistantMessage}', [AssistantController::class, 'update'])->name('update');
    });

    Route::prefix('sites/{site}/pages/{page}/ai-edits')->name('page-edits.')->group(function () {
        Route::get('revisions/{revision}', [PageEditController::class, 'revision'])->name('revision');
        Route::post('revisions/{revision}/restore', [PageEditController::class, 'restore'])->name('restore');
    });

    Route::post('sites/{site}/pages/{page}/field-rewrites', [FieldRewriteController::class, 'store'])
        ->scopeBindings()->middleware('throttle:field-rewrite')->name('field-rewrites.store');
    Route::post('sites/{site}/page-generations', [PageGenerationController::class, 'store'])->middleware('throttle:10,10')->name('page-generations.store');
    Route::get('sites/{site}/page-generations/{pageGeneration}', [PageGenerationController::class, 'show'])->name('page-generations.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
