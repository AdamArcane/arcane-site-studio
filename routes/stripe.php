<?php

use App\Http\Middleware\RequireStripeWebhookSecret;
use Illuminate\Support\Facades\Route;
use Laravel\Cashier\Http\Controllers\WebhookController;

// Signed by Stripe, so it needs no session or CSRF token.
Route::post('stripe/webhook', [WebhookController::class, 'handleWebhook'])
    ->middleware(RequireStripeWebhookSecret::class)
    ->name('cashier.webhook');
