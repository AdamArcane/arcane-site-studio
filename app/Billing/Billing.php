<?php

namespace App\Billing;

use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\Site;
use App\Models\User;
use App\Publishing\CustomDomains;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Subscription;

/**
 * Selling Plus, one subscription per website. Editing and publishing never
 * depend on this: they only ask a website what it is allowed to do.
 */
class Billing
{
    /** Stripe subscriptions that still exist and can still charge. */
    private const OPEN_STATUSES = ['active', 'trialing', 'past_due', 'unpaid', 'incomplete', 'paused'];

    public static function type(Site $site): string
    {
        return 'site-'.$site->getKey();
    }

    /** Both secrets, so webhooks can never be accepted unsigned. */
    public static function configured(): bool
    {
        return (string) config('cashier.secret') !== '' && (string) config('cashier.webhook.secret') !== '';
    }

    /** @return array<string, string> Stripe price ids by interval. */
    public static function priceIds(): array
    {
        if (InvoiceNinjaBilling::selected()) {
            return InvoiceNinjaBilling::productIds();
        }

        return array_filter(array_map(strval(...), (array) config('billing.prices')), fn (string $id) => $id !== '');
    }

    /** Plus is a custom domain today, so there is nothing to sell without them. */
    public static function selling(): bool
    {
        // Hosted limits must not disappear during an Invoice Ninja outage or credential rotation.
        if (InvoiceNinjaBilling::selected()) {
            return true;
        }

        return self::configured() && self::priceIds() !== [] && CustomDomains::enabled();
    }

    public static function visibleTo(User $user): bool
    {
        return self::selling() || $user->subscriptions->isNotEmpty()
            || NinjaBillingAccount::query()->where('user_id', $user->id)->exists();
    }

    /** Whether to suggest Plus to this website's owner: it can be bought, and they lack it. */
    public static function offersUpgrade(Site $site): bool
    {
        return self::selling() && ! $site->isSuspended() && ! $site->hasPlus();
    }

    /**
     * The websites that stop this account creating another: an account may have
     * one website without Plus. None where Plus is not sold.
     *
     * @return Collection<int, Site>
     */
    public static function websitesBlockingAnother(User $user): Collection
    {
        if (! self::selling()) {
            return new Collection;
        }

        /** @var Collection<int, Site> $sites */
        $sites = $user->sites()->whereNull('archived_at')->oldest('id')->get();

        return $sites->reject(fn (Site $site): bool => $site->setRelation('user', $user)->hasPlus())->values();
    }

    /**
     * What each interval costs, read from Stripe. An interval whose price
     * cannot be read is left out rather than sold without a shown amount.
     *
     * @return array<string, array{amount: int, currency: string}>
     */
    public static function prices(): array
    {
        if (InvoiceNinjaBilling::selected()) {
            return CustomDomains::enabled() ? app(InvoiceNinjaBilling::class)->prices() : [];
        }

        $prices = [];
        foreach (self::priceIds() as $interval => $id) {
            $price = rescue(fn () => Cache::remember("billing.price.{$id}", now()->addHour(), function () use ($id): array {
                $price = Cashier::stripe()->prices->retrieve($id);

                return ['amount' => (int) $price->unit_amount, 'currency' => (string) $price->currency];
            }));
            if (is_array($price)) {
                $prices[$interval] = $price;
            }
        }

        return $prices;
    }

    /** The website's subscription that currently pays for Plus, if any. */
    public static function subscription(Site $site): Subscription|NinjaSubscription|null
    {
        $ninja = InvoiceNinjaBilling::latest($site);
        if ($ninja?->valid()) {
            return $ninja;
        }

        /** @var Collection<int, Subscription> $subscriptions */
        $subscriptions = $site->user->subscriptions;

        return $subscriptions
            ->first(fn (Subscription $subscription) => $subscription->type === self::type($site) && $subscription->valid());
    }

    /**
     * Start Stripe Checkout for a website and return the address to send its
     * owner to, or null when Stripe already has a subscription for it.
     */
    public static function checkout(Site $site, string $priceId): ?string
    {
        if (InvoiceNinjaBilling::selected()) {
            if (! CustomDomains::enabled()) {
                return null;
            }

            return app(InvoiceNinjaBilling::class)->checkout($site, $priceId);
        }
        if (InvoiceNinjaBilling::hasOpen($site)) {
            return null;
        }

        $user = $site->user;
        $type = self::type($site);
        $user->createOrGetStripeCustomer();
        $stripe = Cashier::stripe();

        // The webhook may not have arrived yet, so ask Stripe itself.
        $existing = $stripe->subscriptions->all(['customer' => $user->stripeId(), 'status' => 'all', 'limit' => 100]);
        foreach ($existing->autoPagingIterator() as $subscription) {
            if (($subscription->metadata['type'] ?? null) === $type && in_array($subscription->status, self::OPEN_STATUSES, true)) {
                return null;
            }
        }
        // An older checkout tab must not be able to buy the same website twice.
        self::expireCheckouts($user, [$type]);

        $return = route('billing.edit');

        return $user->newSubscription($type, $priceId)->checkout([
            'success_url' => $return.'?checkout='.$site->getKey(),
            'cancel_url' => $return,
            'metadata' => ['site' => $type],
            // The billing portal shows this, so owners can tell subscriptions apart.
            'subscription_data' => ['description' => 'Website: '.$site->getAttribute('name')],
            'integration_identifier' => 'arcane_sites_plus_qhzrvkmw',
        ])->asStripeCheckoutSession()->url;
    }

    /**
     * Stop charging for websites before they or their owner are deleted.
     * Throws when Stripe cannot confirm it, so nothing is deleted while still billed.
     *
     * @param  list<Site>  $sites
     */
    public static function cancel(User $user, array $sites): void
    {
        foreach ($sites as $site) {
            NinjaSubscription::query()->where('site_id', $site->id)->whereNull('cancelled_at')->eachById(
                fn (NinjaSubscription $subscription) => app(InvoiceNinjaBilling::class)->cancel($subscription),
            );
        }
        if (! $user->hasStripeId()) {
            return;
        }
        $types = array_map(self::type(...), $sites);
        self::expireCheckouts($user, $types);

        /** @var Collection<int, Subscription> $subscriptions */
        $subscriptions = $user->subscriptions()->whereIn('type', $types)->get();

        foreach ($subscriptions as $subscription) {
            if ($subscription->stripe_status !== 'canceled') {
                $subscription->noProrate()->cancelNow();
            }
        }
    }

    /** @param list<string> $types */
    private static function expireCheckouts(User $user, array $types): void
    {
        if ($types === [] || ! self::configured()) {
            return;
        }
        $stripe = Cashier::stripe();
        $open = $stripe->checkout->sessions->all(['customer' => $user->stripeId(), 'status' => 'open', 'limit' => 100]);
        foreach ($open->autoPagingIterator() as $session) {
            if (in_array($session->metadata['site'] ?? null, $types, true)) {
                $stripe->checkout->sessions->expire($session->id);
            }
        }
    }
}
