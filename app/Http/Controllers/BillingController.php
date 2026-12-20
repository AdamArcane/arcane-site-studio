<?php

namespace App\Http\Controllers;

use App\Billing\AccountPlan;
use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Models\Site;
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
            return Inertia::render('settings/account-billing', [
                'plan' => AccountPlan::for($user),
                'siteLimit' => AccountPlan::siteLimit($user),
                'activeSites' => AccountPlan::activeSites($user),
                'endsAt' => $user->account_plan_ends_at?->toIso8601String(),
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

    public function checkout(Request $request, Site $site): HttpResponse
    {
        Gate::authorize('update', $site);
        abort_unless(! AccountPlan::enabled() && Billing::selling(), 404);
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

    public function portal(Request $request): HttpResponse
    {
        $user = $request->user();
        abort_unless(! AccountPlan::enabled() && Billing::configured() && $user->hasStripeId(), 404);

        $options = array_filter(['configuration' => (string) config('billing.portal_configuration')]);

        return Inertia::location($this->withStripe(fn (): string => $user->billingPortalUrl(route('billing.edit'), $options)));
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
