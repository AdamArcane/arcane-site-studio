<?php

use App\Http\Controllers\PageController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteProposalController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->scopeBindings()->group(function () {
    Route::get('dashboard', [SiteController::class, 'index'])->name('dashboard');
    Route::resource('sites', SiteController::class)->only(['store', 'show', 'update', 'destroy']);

    Route::resource('sites.pages', PageController::class)
        ->only(['store', 'edit', 'update', 'destroy'])
        ->names('pages');
    Route::put('sites/{site}/pages/{page}/draft', [PageController::class, 'saveDraft'])->name('pages.draft');
    Route::get('sites/{site}/pages/{page}/preview', [PageController::class, 'preview'])->name('pages.preview');

    Route::prefix('sites/{site}/proposals')->name('proposals.')->group(function () {
        Route::get('/', [SiteProposalController::class, 'index'])->name('index');
        Route::post('/', [SiteProposalController::class, 'store'])->middleware('throttle:10,10')->name('store');
        Route::get('{proposal}', [SiteProposalController::class, 'show'])->name('show');
        Route::get('{proposal}/pages/{index}', [SiteProposalController::class, 'edit'])->where('index', '[0-4]')->name('edit');
        Route::put('{proposal}/pages/{index}', [SiteProposalController::class, 'saveDraft'])->where('index', '[0-4]')->name('draft');
        Route::post('{proposal}/apply', [SiteProposalController::class, 'apply'])->name('apply');
    });
});

require __DIR__.'/settings.php';
