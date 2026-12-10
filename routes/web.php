<?php

use App\Http\Controllers\PageController;
use App\Http\Controllers\SiteController;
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
});

require __DIR__.'/settings.php';
