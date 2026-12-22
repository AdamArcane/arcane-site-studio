<?php

namespace App\Http\Controllers;

use App\Billing\AccountPlan;
use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Billing\SiteLimitGrace;
use App\Jobs\ReconcileNinjaAccount;
use App\Models\NinjaBillingAccount;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BillingController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        abort_unless(Billing::visibleTo($user), 404);

        if (AccountPlan::enabled()) {
            $subscription = InvoiceNinjaBilling::selected() ? InvoiceNinjaBilling::latest($user) : null;
            $linked = InvoiceNinjaBilling::selected() && InvoiceNinjaBilling::linked($user);
            $awaitingPayment = $this->awaitingPayment($user);
            $awaitingCancellation = $this->awaitingCancellation($user);

            return Inertia::render('settings/account-billing', [
                'plan' => AccountPlan::for($user),
                'siteLimit' => AccountPlan::siteLimit($user),
                'activeSites' => AccountPlan::activeSites($user),
                'overLimit' => $this->overLimit($user),
                'endsAt' => InvoiceNinjaBilling::selected() ? $subscription?->paid_until?->toIso8601String() : $user->account_plan_ends_at?->toIso8601String(),
                'canManage' => $linked && InvoiceNinjaBilling::configured(),
                'intervals' => InvoiceNinjaBilling::acceptingOrders() && AccountPlan::for($user) === 'free'
                    && ($subscription === null || $subscription->status === 'cancelled') ? array_keys(InvoiceNinjaBilling::planIds()) : [],
                'status' => $subscription?->status,
                'checkoutEnabled' => InvoiceNinjaBilling::acceptingOrders(),
                'awaitingPayment' => $awaitingPayment,
                'awaitingCancellation' => $awaitingCancellation,
            ]);
        }

        $prices = Billing::selling() ? Billing::prices() : [];
        $intervals = array_flip(Billing::priceIds());

        return Inertia::render('settings/billing', [
            'prices' => (object) $prices,
            'canManage' => Billing::configured() && $user->hasStripeId(),
            // The website someone just paid for, until the webhook confirms it.
            'checkout' => $request->integer('checkout') ?: null,
            'websites' => $user->sites()->latest('id')->get()->map(function (Site $site) use ($user, $intervals): array {
                $site->setRelation('user', $user);
                $subscription = Billing::subscription($site);

                return [
                    'id' => (int) $site->getKey(),
                    'name' => (string) $site->getAttribute('name'),
                    'suspended' => $site->suspended_at !== null,
                    // Granted by whoever runs this installation, at no charge.
                    'included' => $site->custom_domains_enabled,
                    'subscription' => $subscription === null ? null : [
                        'interval' => $intervals[(string) $subscription->stripe_price] ?? null,
                        'pastDue' => $subscription->pastDue(),
                        'endsAt' => $subscription->ends_at?->toIso8601String(),
                    ],
                    // Null while nothing limits AI requests.
                    'usage' => Billing::selling() ? [
                        'message' => AiAllowance::for($site, AiAllowance::MESSAGE),
                        'edit' => AiAllowance::for($site, AiAllowance::EDIT),
                        'rewrite' => AiAllowance::for($site, AiAllowance::REWRITE),
                        'generation' => AiAllowance::for($site, AiAllowance::GENERATION),
                    ] : null,
                ];
            }),
        ]);
    }

    /** Which website stays online if the grace period ends while over the limit. */
    public function keepSite(Request $request): RedirectResponse
    {
        abort_unless(AccountPlan::enabled(), 404);
        $user = $request->user();
        $id = $request->validate([
            'site' => ['required', 'integer', Rule::exists('sites', 'id')->where('user_id', $user->id)->whereNull('archived_at')],
        ])['site'];

        $user->forceFill(['keep_site_id' => (int) $id])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your choice is saved.']);

        return to_route('billing.edit');
    }

    /** @return array{deadline: ?string, keptSiteId: int, websites: list<array{id: int, name: string}>}|null */
    private function overLimit(User $user): ?array
    {
        if ($user->is_admin || AccountPlan::activeSites($user) <= AccountPlan::siteLimit($user)) {
            return null;
        }
        $ranked = SiteLimitGrace::ranked($user);

        return [
            'deadline' => $user->site_limit_deadline?->toIso8601String(),
            'keptSiteId' => (int) $ranked->firstOrFail()->getKey(),
            'websites' => array_values($ranked->sortBy('id')->map(fn (Site $site): array => [
                'id' => (int) $site->getKey(),
                'name' => (string) $site->getAttribute('name'),
            ])->all()),
        ];
    }

    public function checkout(Request $request, Site $site): HttpResponse
    {
        Gate::authorize('update', $site);
        abort_unless(AccountPlan::enabled() === false && Billing::selling(), 404);
        abort_if($site->isSuspended(), 403);
        $prices = Billing::priceIds();
        $interval = $request->validate(['interval' => ['required', Rule::in(array_keys($prices))]])['interval'];

        $url = $this->withStripe(fn (): ?string => Cache::lock("billing-user-{$site->user_id}", 30)->block(
            5,
            fn (): ?string => Billing::subscription($site->fresh() ?? $site) === null
                ? Billing::checkout($site, $prices[$interval])
                : null,
        ));

        if ($url === null) {
            throw ValidationException::withMessages([
                'billing' => 'This website already has a subscription. It can take a minute to appear here.',
            ]);
        }

        return Inertia::location($url);
    }

    public function accountCheckout(Request $request): HttpResponse
    {
        abort_unless(InvoiceNinjaBilling::acceptingOrders(), 404);
        $user = $request->user();
        $interval = $request->validate(['interval' => ['required', Rule::in(array_keys(InvoiceNinjaBilling::planIds()))]])['interval'];
        try {
            if (InvoiceNinjaBilling::ssoEnabled()) {
                $handoff = Cache::lock('billing-user-'.$user->id, 300)->block(5, function () use ($user, $interval): array {
                    $billing = app(InvoiceNinjaBilling::class);
                    $billing->provision($user);

                    return $billing->ssoHandoff($user, $interval);
                });
                $this->markCheckoutStarted($user->id);

                return $this->handoff($request, $handoff);
            }

            $url = Cache::lock('billing-user-'.$user->id, 300)->block(5, function () use ($user, $interval): string {
                $billing = app(InvoiceNinjaBilling::class);
                $billing->provision($user);

                return $billing->checkout($user, $interval);
            });
        } catch (InvoiceNinjaException $exception) {
            throw ValidationException::withMessages(['billing' => $this->billingError($exception)]);
        }
        $this->markCheckoutStarted($user->id);

        return Inertia::location($url);
    }

    public function portal(Request $request): HttpResponse
    {
        $user = $request->user();
        if (InvoiceNinjaBilling::selected()) {
            abort_unless(InvoiceNinjaBilling::configured() && InvoiceNinjaBilling::linked($user), 404);
            try {
                if (InvoiceNinjaBilling::ssoEnabled()) {
                    return $this->handoff($request, app(InvoiceNinjaBilling::class)->ssoHandoff($user));
                }

                return Inertia::location(app(InvoiceNinjaBilling::class)->portal($user));
            } catch (InvoiceNinjaException $exception) {
                throw ValidationException::withMessages(['billing' => $this->billingError($exception)]);
            }
        }
        abort_unless(AccountPlan::enabled() === false && Billing::configured() && $user->hasStripeId(), 404);

        $options = array_filter(['configuration' => (string) config('billing.portal_configuration')]);

        return Inertia::location($this->withStripe(fn (): string => $user->billingPortalUrl(route('billing.edit'), $options)));
    }

    /**
     * Invoice Ninja confirms a payment by webhook, which can land after the owner
     * returns. A started checkout is remembered for a while so the page can say it
     * is waiting and ask for a fresh sync, instead of showing the old plan.
     */
    private function markCheckoutStarted(int $userId): void
    {
        Cache::put('billing-awaiting-'.$userId, true, now()->addMinutes(15));
    }

    private function awaitingPayment(User $user): bool
    {
        $key = 'billing-awaiting-'.$user->id;
        if (! InvoiceNinjaBilling::selected() || ! Cache::has($key)) {
            return false;
        }
        if (AccountPlan::for($user) !== 'free') {
            Cache::forget($key);

            return false;
        }
        $this->requestSync($user);

        return true;
    }

    /** The portal told us about a cancellation that this account's record has not caught up with yet. */
    private function awaitingCancellation(User $user): bool
    {
        $key = 'billing-cancelling-'.$user->id;
        if (! InvoiceNinjaBilling::selected() || ! Cache::has($key)) {
            return false;
        }
        if (InvoiceNinjaBilling::latest($user)?->status === 'cancelled') {
            Cache::forget($key);

            return false;
        }
        $this->requestSync($user);

        return true;
    }

    /** The page polls while waiting, so limit how often it asks for a sync. */
    private function requestSync(User $user): void
    {
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->first();
        if ($account !== null && Cache::add('billing-nudge-'.$user->id, true, 10)) {
            ReconcileNinjaAccount::dispatch($account->id);
        }
    }

    /** @param  array{code: string, action: string} $handoff */
    private function handoff(Request $request, array $handoff): HttpResponse
    {
        $request->session()->put('billing.sso_handoff', $handoff + [
            'user_id' => $request->user()->id,
            'expires' => now()->addSeconds(55)->timestamp,
        ]);

        return Inertia::location(route('billing.sso-handoff'));
    }

    public function ssoHandoff(Request $request): HttpResponse
    {
        abort_unless(InvoiceNinjaBilling::ssoEnabled(), 404);
        $handoff = $request->session()->pull('billing.sso_handoff');
        if (is_array($handoff) === false || ($handoff['user_id'] ?? null) !== $request->user()->id
            || ($handoff['expires'] ?? 0) <= now()->timestamp || $request->user()->suspended_at !== null) {
            return redirect()->route('billing.edit')->withErrors(['billing' => 'Billing sign-in expired. Try again.']);
        }

        $nonce = bin2hex(random_bytes(16));
        $origin = rtrim((string) config('billing.ninja.portal_url'), '/');

        // The code is in the top-level form body only, never a URL or Inertia props.
        return response()->view('billing.sso-handoff', [
            'code' => $handoff['code'],
            'action' => $handoff['action'],
            'nonce' => $nonce,
        ])->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'strict-origin')
            ->header('Content-Security-Policy', "default-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action {$origin}; script-src 'nonce-{$nonce}'");
    }

    private function billingError(InvoiceNinjaException $exception): string
    {
        $message = $exception->getMessage();

        return str_contains($message, 'Invoice Ninja')
            ? 'Billing is temporarily unavailable. Please try again or contact support.'
            : $message;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function withStripe(callable $call): mixed
    {
        try {
            return $call();
        } catch (ApiErrorException $exception) {
            report($exception);

            throw ValidationException::withMessages(['billing' => 'Stripe could not be reached. Try again in a moment.']);
        }
    }
}
