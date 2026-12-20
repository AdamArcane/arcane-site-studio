<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\Site;
use Illuminate\Contracts\Cache\LockTimeoutException;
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

        $prices = Billing::selling() ? Billing::prices() : [];
        $intervals = array_flip(Billing::priceIds());

        return Inertia::render('settings/billing', [
            'prices' => (object) $prices,
            'provider' => InvoiceNinjaBilling::selected() ? 'invoice_ninja' : 'stripe',
            'canManage' => InvoiceNinjaBilling::selected()
                ? InvoiceNinjaBilling::configured() && NinjaBillingAccount::query()->where('user_id', $user->id)->whereNotNull('client_id')->exists()
                : Billing::configured() && $user->hasStripeId(),
            // The website someone just paid for, until the webhook confirms it.
            'checkout' => $request->integer('checkout') ?: null,
            'websites' => $user->sites()->latest('id')->get()->map(function (Site $site) use ($user, $intervals): array {
                $site->setRelation('user', $user);
                $subscription = Billing::subscription($site);
                $ninja = InvoiceNinjaBilling::latest($site);

                return [
                    'id' => (int) $site->getKey(),
                    'name' => (string) $site->getAttribute('name'),
                    'suspended' => $site->suspended_at !== null,
                    // Granted by whoever runs this installation, at no charge.
                    'included' => $site->custom_domains_enabled,
                    'ninjaStatus' => $ninja?->status,
                    'ninjaInterval' => $ninja?->interval,
                    'ninjaCanCancel' => $ninja !== null && $ninja->cancelled_at === null,
                    'ninjaNeedsReview' => $ninja?->sync_error !== null,
                    'subscription' => $subscription instanceof NinjaSubscription ? [
                        'interval' => $subscription->interval,
                        'pastDue' => $subscription->pastDue(),
                        'endsAt' => $subscription->status === 'cancelled' ? $subscription->paid_until?->toIso8601String() : null,
                        'paidUntil' => $subscription->paid_until?->toIso8601String(),
                    ] : ($subscription === null ? null : [
                        'interval' => $intervals[(string) $subscription->stripe_price] ?? null,
                        'pastDue' => $subscription->pastDue(),
                        'endsAt' => $subscription->ends_at?->toIso8601String(),
                    ]),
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

    public function checkout(Request $request, Site $site): HttpResponse
    {
        Gate::authorize('update', $site);
        abort_unless(Billing::selling(), 404);
        abort_if($site->isSuspended() || $site->archived_at !== null, 403);
        $prices = Billing::priceIds();
        $interval = $request->validate(['interval' => ['required', Rule::in(array_keys($prices))]])['interval'];

        $url = $this->withBilling(fn (): ?string => Cache::lock("billing-user-{$site->user_id}", 300)->block(
            5,
            function () use ($site, $prices, $interval): ?string {
                $current = Site::query()->findOrFail($site->id);

                return Billing::subscription($current) === null && ! $current->custom_domains_enabled
                    ? Billing::checkout($current, $prices[$interval])
                    : null;
            },
        ));

        if ($url === null) {
            throw ValidationException::withMessages([
                'billing' => 'This website already has a subscription. It can take a minute to appear here.',
            ]);
        }

        return Inertia::location($url);
    }

    public function portal(Request $request): HttpResponse
    {
        $user = $request->user();
        if (InvoiceNinjaBilling::selected()) {
            abort_unless(InvoiceNinjaBilling::configured(), 404);

            return Inertia::location($this->withBilling(fn (): string => app(InvoiceNinjaBilling::class)->portal($user)));
        }
        abort_unless(Billing::configured() && $user->hasStripeId(), 404);

        $options = array_filter(['configuration' => (string) config('billing.portal_configuration')]);

        return Inertia::location($this->withBilling(fn (): string => $user->billingPortalUrl(route('billing.edit'), $options)));
    }

    public function cancelPlan(Site $site): HttpResponse
    {
        Gate::authorize('update', $site);
        $this->withBilling(fn () => Cache::lock("billing-user-{$site->user_id}", 300)->block(5, function () use ($site): void {
            $subscription = InvoiceNinjaBilling::latest($site);
            abort_if($subscription === null, 404);
            app(InvoiceNinjaBilling::class)->cancel($subscription);
        }));

        return to_route('billing.edit');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function withBilling(callable $call): mixed
    {
        try {
            return $call();
        } catch (InvoiceNinjaException $exception) {
            throw ValidationException::withMessages(['billing' => $exception->getMessage()]);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['billing' => 'Billing is processing another request. Try again shortly.']);
        } catch (ApiErrorException $exception) {
            report($exception);

            throw ValidationException::withMessages(['billing' => 'Stripe could not be reached. Try again in a moment.']);
        }
    }
}
