<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', EnsureAdmin::class])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'usage'])->name('usage');
    Route::get('accounts', [AdminController::class, 'accounts'])->name('accounts');
    Route::get('websites', [AdminController::class, 'websites'])->name('websites');
    Route::patch('accounts/{user}/suspension', [AdminController::class, 'suspendAccount'])->name('accounts.suspension');
    Route::patch('websites/{site}/suspension', [AdminController::class, 'suspendWebsite'])->name('websites.suspension');
    Route::patch('websites/{site}/custom-domains', [AdminController::class, 'customDomains'])->name('websites.custom-domains');
    Route::get('settings', [AdminController::class, 'settings'])->name('settings');
    Route::patch('settings', [AdminController::class, 'updateSettings'])->name('settings.update');
    Route::patch('settings/models', [AdminController::class, 'updateModels'])->name('settings.models');
    Route::post('settings/models/refresh', [AdminController::class, 'refreshModels'])->middleware('throttle:6,1')->name('settings.models.refresh');
});
