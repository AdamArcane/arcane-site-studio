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

        $client = $request->input('client') ?? $request->input('client_id') ?? $request->input('data.client_id');
        $account = is_string($client) && strlen($client) <= 128
            ? NinjaBillingAccount::query()->where('client_id', $client)->first()
            : null;
        if ($request->input('context') === 'is_eligible') {
            $eligible = false;
            $contact = $request->input('contact');
            $plan = $request->input('subscription');
            if ($account !== null && is_string($contact) && is_string($plan)) {
                try {
                    $eligible = Cache::lock('billing-user-'.$account->user_id, 300)->block(5, fn (): bool => $billing->eligible($account, $contact, $plan));
                } catch (InvoiceNinjaException) {
                    // Deny rather than permit checkout when verification fails.
                }
            }

            return response()->json(['status_code' => $eligible ? 200 : 403, 'message' => $eligible ? 'Eligible' : 'Contact Arcane Sites support before purchasing.']);
        }

        // No callback amounts, dates, or payment statuses are trusted.
        if ($account !== null) {
            ReconcileNinjaAccount::dispatch($account->id);
        }

        return response()->json(['status_code' => 200, 'message' => 'Accepted'], 202);
    }
}
