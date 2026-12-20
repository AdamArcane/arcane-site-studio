<?php

namespace App\Http\Controllers;

use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Jobs\ReconcileNinjaAccount;
use App\Models\NinjaBillingAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class InvoiceNinjaWebhookController extends Controller
{
    public function __invoke(Request $request, InvoiceNinjaBilling $billing): Response
    {
        $secret = (string) config('billing.ninja.webhook_token');
        abort_unless(InvoiceNinjaBilling::selected() && strlen($secret) >= 32, 404);
        abort_unless(hash_equals($secret, (string) $request->header('X-Arcane-Webhook-Token')), 403);

        // Native Payment Links wrap the event in a body object; generic events are flat.
        $body = $request->input('body', $request->all());
        abort_unless(is_array($body), 400);
        $client = $body['client'] ?? $body['client_id'] ?? data_get($body, 'data.client_id');
        $account = is_string($client) && strlen($client) <= 128
            ? NinjaBillingAccount::query()->where('client_id', $client)->first()
            : null;
        if (($body['context'] ?? null) === 'is_eligible') {
            $eligible = false;
            $contact = $body['contact'] ?? null;
            $plan = $body['subscription'] ?? null;
            if ($account !== null && is_string($contact) && is_string($plan)) {
                try {
                    $eligible = Cache::lock('billing-user-'.$account->user_id, 300)->block(5, fn (): bool => $billing->eligible($account, $contact, $plan));
                } catch (InvoiceNinjaException) {
                    // Deny rather than permit checkout when verification fails.
                }
            }

            // Invoice Ninja only lets the purchase continue when the message is exactly "Success".
            return response()->json(['status_code' => $eligible ? 200 : 403, 'message' => $eligible ? 'Success' : 'Contact Arcane Sites support before purchasing.']);
        }

        // No callback amounts, dates, or payment statuses are trusted.
        if ($account !== null) {
            // Only a hint for the plan page to say it is catching up; the sync decides the plan.
            if (($body['context'] ?? null) === 'cancellation') {
                Cache::put('billing-cancelling-'.$account->user_id, true, now()->addMinutes(15));
            }
            ReconcileNinjaAccount::dispatch($account->id);
        }

        return response()->json(['status_code' => 200, 'message' => 'Accepted'], 202);
    }
}
