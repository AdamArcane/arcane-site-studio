<?php

use App\Http\Controllers\InvoiceNinjaWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('billing/invoice-ninja/webhook', InvoiceNinjaWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('invoice-ninja.webhook');
