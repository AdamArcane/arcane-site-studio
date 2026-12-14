<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Without a signing secret Cashier would accept any request as a Stripe event. */
class RequireStripeWebhookSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if((string) config('cashier.webhook.secret') === '', 404);

        return $next($request);
    }
}
