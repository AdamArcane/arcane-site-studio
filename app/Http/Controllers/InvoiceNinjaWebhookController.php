<?php

namespace App\Http\Controllers;

use App\Jobs\ReconcileNinjaSubscription;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvoiceNinjaWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $secret = (string) config('billing.ninja.webhook_token');
        abort_unless(strlen($secret) >= 32, 404);
        abort_unless(hash_equals($secret, (string) $request->header('X-Arcane-Webhook-Token')), 403);

        // The body is only a hint about which account to reconcile. Never use
        // webhook amounts, status, dates, or external IDs to grant access.
        $client = $request->input('client_id') ?? $request->input('data.client_id');
        if (is_string($client) && strlen($client) <= 128) {
            $account = NinjaBillingAccount::query()->where('client_id', $client)->first();
            if ($account !== null) {
                NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)
                    ->whereNotNull('recurring_id')->eachById(fn (NinjaSubscription $subscription) => ReconcileNinjaSubscription::dispatch($subscription->id));
            }
        }

        return response()->noContent(202);
    }
}
