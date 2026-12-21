<?php

namespace App\Billing\InvoiceNinja;

use App\Billing\AccountPlan;
use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Native Invoice Ninja Payment Links own checkout and charging; Studio verifies account access. */
class InvoiceNinjaBilling
{
    public function __construct(private InvoiceNinjaApi $api) {}

    public static function selected(): bool
    {
        return AccountPlan::enabled() && config('billing.provider') === 'invoice_ninja';
    }

    public static function configured(): bool
    {
        return self::selected() && (string) config('billing.ninja.url') !== ''
            && (string) config('billing.ninja.token') !== ''
            && (string) config('billing.ninja.portal_url') !== '';
    }

    public static function acceptingOrders(): bool
    {
        return self::configured() && (bool) config('billing.ninja.checkout_enabled')
            && strlen((string) config('billing.ninja.webhook_token')) >= 32;
    }

    /** @return array<string, string> */
    public static function planIds(): array
    {
        return array_filter(array_map(strval(...), (array) config('billing.ninja.plans')), fn (string $id) => $id !== '');
    }

    public static function linked(User $user): bool
    {
        return NinjaBillingAccount::query()->where('user_id', $user->id)->whereNotNull('client_id')->whereNotNull('contact_id')->exists();
    }

    public static function latest(User $user): ?NinjaSubscription
    {
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->first();

        return $account === null ? null : NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->latest('id')->first();
    }

    /**
     * The returned record must contain the current verified contact, never an unrelated primary contact.
     *
     * @return array<string, mixed>
     */
    private function contact(User $user, NinjaBillingAccount $account): array
    {
        if ($account->client_id === null || $account->contact_id === null || $user->email_verified_at === null) {
            throw new InvoiceNinjaException('Your billing account needs to be linked.');
        }
        $client = $this->api->item('GET', 'clients/'.$this->api->id($account->client_id));
        if ($client['id'] !== $account->client_id || ! empty($client['is_deleted']) || ! empty($client['archived_at'])
            || (string) data_get($client, 'settings.currency_id') !== (string) config('billing.ninja.usd_currency_id')) {
            throw new InvoiceNinjaException('Your billing account needs operator review (active USD client required).');
        }
        /** @var mixed $contacts */
        $contacts = $client['contacts'] ?? [];
        if (is_array($contacts)) {
            foreach ($contacts as $contact) {
                if (is_array($contact) && ($contact['id'] ?? null) === $account->contact_id
                    && strcasecmp((string) ($contact['email'] ?? ''), $user->email) === 0
                    && empty($contact['archived_at']) && empty($contact['is_locked'])) {
                    return $contact;
                }
            }
        }

        throw new InvoiceNinjaException('Your billing contact no longer matches your verified email. Contact support.');
    }

    /**
     * Gives a first-time buyer their billing client. An email that already has
     * one is left for an operator: it may carry another product's invoices.
     * Call while holding the account's billing lock.
     */
    public function provision(User $user): void
    {
        if (self::linked($user)) {
            return;
        }
        $this->assertMayBuy($user);
        if ($user->email_verified_at === null) {
            throw new InvoiceNinjaException('Verify your email address before buying Plus.');
        }

        $account = NinjaBillingAccount::query()->firstOrCreate(['user_id' => $user->id], ['reference' => 'AS-'.Str::ulid()]);

        // Matched again here, in case the provider ignores the email filter.
        $existing = array_values(array_filter(
            $this->api->all('clients', ['email' => $user->email]),
            fn (array $client): bool => collect((array) ($client['contacts'] ?? []))
                ->contains(fn (mixed $contact): bool => is_array($contact)
                    && strcasecmp((string) ($contact['email'] ?? ''), $user->email) === 0),
        ));

        // A client carrying this account's reference is ours, from an attempt that did not finish.
        $ours = count($existing) === 1 && ($existing[0]['id_number'] ?? null) === $account->reference;
        if ($existing !== [] && ! $ours) {
            throw new InvoiceNinjaException('Your email already has a billing record. Contact support to connect it.');
        }

        $client = $ours ? $existing[0] : $this->api->item('POST', 'clients', [
            'name' => $user->name,
            'id_number' => $account->reference,
            'currency_code' => 'USD',
            'settings' => ['currency_id' => (string) config('billing.ninja.usd_currency_id')],
            'contacts' => [['first_name' => $user->name, 'email' => $user->email, 'send_email' => true]],
        ]);

        $this->link($user, (string) $client['id']);
    }

    /** Whether deleting the Studio account would leave no purchase behind. */
    public function neverBought(User $user): bool
    {
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->first();
        if ($account === null || $account->client_id === null) {
            return true;
        }
        if (! self::configured() || NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->exists()) {
            return false;
        }
        try {
            $this->assertNoOpen($account);
        } catch (InvoiceNinjaException) {
            return false;
        }

        return true;
    }

    private function assertMayBuy(User $user): void
    {
        if (! self::acceptingOrders() || $user->suspended_at !== null || $user->stripe_id !== null || $user->subscriptions()->exists()) {
            throw new InvoiceNinjaException('This account is not eligible to purchase Plus.');
        }
    }

    /** Used by provisioning and by operators; both the contact and the verified Studio email must match. */
    public function link(User $user, string $clientId): void
    {
        if ($user->email_verified_at === null) {
            throw new InvoiceNinjaException('The Studio email must be verified.');
        }
        $client = $this->api->item('GET', 'clients/'.$this->api->id($clientId));
        if ($client['id'] !== $clientId || ! empty($client['is_deleted']) || ! empty($client['archived_at'])
            || (string) data_get($client, 'settings.currency_id') !== (string) config('billing.ninja.usd_currency_id')) {
            throw new InvoiceNinjaException('The client must be active and explicitly configured in USD.');
        }

        $matches = [];
        $contacts = $client['contacts'] ?? [];
        if (is_array($contacts)) {
            foreach ($contacts as $contact) {
                if (is_array($contact) && is_string($contact['id'] ?? null)
                    && strcasecmp((string) ($contact['email'] ?? ''), $user->email) === 0
                    && empty($contact['archived_at']) && empty($contact['is_locked'])) {
                    $matches[] = $contact['id'];
                }
            }
        }
        if (count($matches) !== 1) {
            throw new InvoiceNinjaException('Exactly one active contact must match the verified Studio email.');
        }

        $account = NinjaBillingAccount::query()->firstOrCreate(['user_id' => $user->id], ['reference' => 'AS-'.Str::ulid()]);
        if ($account->client_id !== null && ($account->client_id !== $clientId || $account->contact_id !== $matches[0])) {
            throw new InvoiceNinjaException('This account is already linked. Review it before changing billing ownership.');
        }
        if (NinjaBillingAccount::query()->where('client_id', $clientId)->where('user_id', '!=', $user->id)->exists()) {
            throw new InvoiceNinjaException('This client is already linked to another Studio account.');
        }
        $account->forceFill(['client_id' => $clientId, 'contact_id' => $matches[0]])->save();
    }

    public function portal(User $user): string
    {
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->firstOrFail();
        $contact = $this->contact($user, $account);

        return $this->api->portalLink((string) ($contact['link'] ?? ''));
    }

    public static function ssoEnabled(): bool
    {
        return self::configured() && (bool) config('billing.ninja.sso_enabled');
    }

    /** @return array{code: string, action: string} */
    public function ssoHandoff(User $user, ?string $interval = null): array
    {
        if (! self::ssoEnabled() || $user->suspended_at !== null) {
            throw new InvoiceNinjaException('Billing sign-in is unavailable.');
        }
        $app = (string) config('billing.ninja.sso_app');
        $secret = (string) config('billing.ninja.sso_secret');
        $origin = rtrim((string) config('billing.ninja.portal_url'), '/');
        if (strlen($secret) < 32 || preg_match('/\A[a-z0-9_-]{1,40}\z/', $app) !== 1
            || preg_match('~\Ahttps://[a-zA-Z0-9.-]+(?::[0-9]+)?\z~', $origin) !== 1) {
            throw new InvoiceNinjaException('Billing sign-in requires operator configuration.');
        }

        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->first();
        if ($account === null) {
            throw new InvoiceNinjaException('Your billing account is not set up yet. Start from Plan and billing.');
        }
        $contact = $this->contact($user, $account);
        if ($interval !== null) {
            // Reuse all existing provider checks, without creating a recurring invoice.
            $this->checkout($user, $interval);
        }

        $payload = [
            'client_id' => $account->client_id,
            'contact_id' => $contact['id'],
            'email_hash' => hash('sha256', strtolower(trim($user->email))),
        ];
        if ($interval !== null) {
            $payload['plan_id'] = self::planIds()[$interval];
        }

        $response = $this->api->request('POST', 'arcane/billing-sso/'.$app, $payload, [
            'X-Arcane-Billing-SSO' => $secret,
        ]);
        $code = $response['code'] ?? null;
        if (! is_string($code) || preg_match('/\A[a-f0-9]{64}\z/', $code) !== 1) {
            throw new InvoiceNinjaException('Billing sign-in returned an invalid response.');
        }

        return [
            'code' => $code,
            'action' => $this->api->portalLink($origin.'/client/arcane/billing-sso/'.$app),
        ];
    }

    /** @return array{key: string, amount: int, url: string} */
    private function plan(string $id, string $interval): array
    {
        $plan = $this->api->item('GET', 'subscriptions/'.$this->api->id($id));
        $productId = (string) ($plan['recurring_product_ids'] ?? '');
        if (($plan['id'] ?? null) !== $id || ! empty($plan['is_deleted']) || ! empty($plan['archived_at'])
            || (int) ($plan['frequency_id'] ?? 0) !== ($interval === 'monthly' ? 5 : 10)
            || (string) ($plan['currency_id'] ?? '') !== (string) config('billing.ninja.usd_currency_id')
            || ! empty($plan['trial_enabled']) || ! empty($plan['allow_query_overrides'])
            || ! empty($plan['allow_plan_changes']) || ! empty($plan['per_seat_enabled'])
            || ! empty($plan['promo_discount']) || ! empty($plan['product_ids'])
            || ! empty($plan['optional_product_ids']) || ! empty($plan['optional_recurring_product_ids'])
            || empty($plan['registration_required']) || $productId === '') {
            throw new InvoiceNinjaException('The native subscription needs operator review.');
        }
        $product = $this->api->item('GET', 'products/'.$this->api->id($productId));
        $key = (string) ($product['product_key'] ?? '');
        $price = $product['price'] ?? null;
        if ($product['id'] !== $productId || $key === '' || ! is_numeric($price) || (float) $price <= 0
            || ! empty($product['is_deleted']) || ! empty($product['archived_at'])) {
            throw new InvoiceNinjaException('The subscription product is unavailable.');
        }

        return ['key' => $key, 'amount' => (int) round((float) $price * 100), 'url' => $this->api->portalLink((string) ($plan['purchase_page'] ?? ''))];
    }

    public function eligible(NinjaBillingAccount $account, string $contactId, string $planId): bool
    {
        if (! self::acceptingOrders() || $account->contact_id !== $contactId || ! in_array($planId, self::planIds(), true)) {
            return false;
        }
        $user = User::query()->findOrFail($account->user_id);
        $interval = array_search($planId, self::planIds(), true);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return false;
        }
        $this->checkout($user, $interval);

        return true;
    }

    public function checkout(User $user, string $interval): string
    {
        $this->assertMayBuy($user);
        $plan = self::planIds()[$interval] ?? null;
        if ($plan === null) {
            throw new InvoiceNinjaException('This billing interval is unavailable.');
        }
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->first();
        if ($account === null) {
            throw new InvoiceNinjaException('Your billing account is not set up yet. Start from Plan and billing.');
        }
        $this->contact($user, $account);
        $this->assertNoOpen($account);

        return $this->plan($plan, $interval)['url'];
    }

    /** Used for the authenticated native eligibility webhook too. */
    public function assertNoOpen(NinjaBillingAccount $account): void
    {
        $existing = NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->latest('id')->first();
        if ($existing !== null && ($existing->status !== 'cancelled' || $existing->valid())) {
            throw new InvoiceNinjaException('There is already a subscription for this account.');
        }
        foreach ($this->api->all('recurring_invoices', ['client_id' => $account->client_id, 'status' => 'active,archived,deleted']) as $invoice) {
            if (($invoice['client_id'] ?? null) === $account->client_id
                && in_array($invoice['subscription_id'] ?? null, self::planIds(), true)
                && ! $this->stopped($invoice)) {
                throw new InvoiceNinjaException('There is already a native subscription for this account.');
            }
        }
    }

    /** @param array<string, mixed> $recurring */
    private function stopped(array $recurring): bool
    {
        return in_array((int) ($recurring['status_id'] ?? 0), [3, 4], true)
            || ! empty($recurring['is_deleted']) || ! empty($recurring['archived_at']);
    }

    /** Attach only to a verified, prelinked customer. The ID is a hint, not proof. */
    public function attach(NinjaBillingAccount $account, string $recurringId): NinjaSubscription
    {
        $user = User::query()->findOrFail($account->user_id);
        if ($user->stripe_id !== null || $user->subscriptions()->exists()) {
            throw new InvoiceNinjaException('The previous Stripe account requires review.');
        }
        $this->contact($user, $account);
        $recurring = $this->api->item('GET', 'recurring_invoices/'.$this->api->id($recurringId));
        $planId = (string) ($recurring['subscription_id'] ?? '');
        $interval = array_search($planId, self::planIds(), true);
        if (($recurring['id'] ?? null) !== $recurringId || ($recurring['client_id'] ?? null) !== $account->client_id
            || ! in_array($interval, ['monthly', 'yearly'], true)) {
            throw new InvoiceNinjaException('The recurring invoice is not a configured account subscription.');
        }
        $existing = NinjaSubscription::query()->where('recurring_id', $recurringId)->first();
        if ($existing !== null) {
            if ($existing->ninja_billing_account_id !== $account->id) {
                throw new InvoiceNinjaException('The subscription belongs to another account.');
            }

            return $existing;
        }
        $previous = NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->latest('id')->first();
        if ($previous !== null && ($previous->status !== 'cancelled' || $previous->valid())) {
            throw new InvoiceNinjaException('Multiple subscriptions require operator review.');
        }
        $product = $this->plan($planId, $interval);
        if ((int) ($recurring['frequency_id'] ?? 0) !== ($interval === 'monthly' ? 5 : 10)
            || data_get($recurring, 'line_items.0.product_key') !== $product['key']
            || (int) round((float) data_get($recurring, 'line_items.0.cost', 0) * 100) !== $product['amount']) {
            throw new InvoiceNinjaException('The recurring invoice terms do not match the configured plan.');
        }

        return NinjaSubscription::query()->create([
            'ninja_billing_account_id' => $account->id,
            'reference' => 'AS-'.Str::ulid(),
            'recurring_id' => $recurringId,
            'plan_id' => $planId,
            'interval' => $interval,
            'product_key' => $product['key'],
            'amount' => $product['amount'],
            'status' => 'pending',
        ]);
    }

    public function syncAccount(NinjaBillingAccount $account): void
    {
        // Reconcile all mapped terms first, including cancelled terms and refunds.
        foreach (NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->get() as $subscription) {
            $this->reconcile($subscription);
        }
        $known = NinjaSubscription::query()->where('ninja_billing_account_id', $account->id)->pluck('recurring_id')->all();
        $candidates = array_values(array_filter(
            $this->api->all('recurring_invoices', ['client_id' => $account->client_id, 'status' => 'active,archived,deleted']),
            fn (array $invoice): bool => ($invoice['client_id'] ?? null) === $account->client_id
                && in_array($invoice['subscription_id'] ?? null, self::planIds(), true)
                && ! $this->stopped($invoice) && ! in_array($invoice['id'], $known, true),
        ));
        if (count($candidates) > 1) {
            throw new InvoiceNinjaException('Multiple native subscriptions require review.');
        }
        if ($candidates !== []) {
            $this->reconcile($this->attach($account, (string) $candidates[0]['id']));
        }
    }

    /** @return array<string, mixed> */
    private function recurring(NinjaSubscription $subscription): array
    {
        $recurring = $this->api->item('GET', 'recurring_invoices/'.$this->api->id((string) $subscription->recurring_id));
        if (($recurring['id'] ?? null) !== $subscription->recurring_id
            || ($recurring['client_id'] ?? null) !== $subscription->account->client_id
            || ($recurring['subscription_id'] ?? null) !== $subscription->plan_id
            || (int) ($recurring['frequency_id'] ?? 0) !== ($subscription->interval === 'monthly' ? 5 : 10)) {
            throw new InvoiceNinjaException('The recurring invoice does not match this account plan.');
        }

        return $recurring;
    }

    /** @return list<array<string, mixed>> */
    private function invoices(NinjaSubscription $subscription): array
    {
        $records = $this->api->all('invoices', ['client_id' => $subscription->account->client_id, 'status' => 'active,archived,deleted']);

        return array_values(array_filter($records, fn (array $invoice): bool => ($invoice['recurring_id'] ?? null) === $subscription->recurring_id
            && ($invoice['client_id'] ?? null) === $subscription->account->client_id
            && (empty($invoice['subscription_id']) || $invoice['subscription_id'] === $subscription->plan_id)));
    }

    /** @param  array<string, mixed>  $invoice */
    public function paid(NinjaSubscription $subscription, array $invoice): bool
    {
        $line = data_get($invoice, 'line_items.0');
        $amount = $invoice['amount'] ?? null;
        $balance = $invoice['balance'] ?? null;
        $paid = $invoice['paid_to_date'] ?? null;

        return ($invoice['recurring_id'] ?? null) === $subscription->recurring_id
            && ($invoice['client_id'] ?? null) === $subscription->account->client_id
            && (empty($invoice['subscription_id']) || $invoice['subscription_id'] === $subscription->plan_id)
            && (int) ($invoice['status_id'] ?? 0) === 4
            && empty($invoice['is_deleted'])
            && is_numeric($amount) && is_numeric($balance) && is_numeric($paid)
            && (int) round((float) $amount * 100) >= $subscription->amount
            && (int) round((float) $balance * 100) === 0
            && (int) round((float) $paid * 100) >= (int) round((float) $amount * 100)
            && is_array($line) && ($line['product_key'] ?? null) === $subscription->product_key
            && (float) ($line['quantity'] ?? 0) === 1.0
            && (int) round((float) ($line['cost'] ?? 0) * 100) === $subscription->amount;
    }

    /** A complete authenticated read replaces, rather than increments, coverage. */
    public function reconcile(NinjaSubscription $subscription): void
    {
        $recurring = $this->recurring($subscription);
        $invoices = $this->invoices($subscription);
        // A missing list row is not proof of a refund. Confirm a previously
        // settled invoice by ID, including if it was archived or deleted.
        if ($subscription->paid_invoice_id !== null && ! in_array($subscription->paid_invoice_id, array_column($invoices, 'id'), true)) {
            $previous = $this->api->item('GET', 'invoices/'.$this->api->id($subscription->paid_invoice_id));
            if (($previous['id'] ?? null) !== $subscription->paid_invoice_id
                || ($previous['client_id'] ?? null) !== $subscription->account->client_id
                || ($previous['recurring_id'] ?? null) !== $subscription->recurring_id
                || (! empty($previous['subscription_id']) && $previous['subscription_id'] !== $subscription->plan_id)) {
                throw new InvoiceNinjaException('Previously settled invoice does not match the order.');
            }
            $invoices[] = $previous;
        }

        $paidUntil = null;
        $paidInvoiceId = null;
        foreach ($invoices as $invoice) {
            if (! $this->paid($subscription, $invoice)) {
                continue;
            }
            $date = (string) ($invoice['date'] ?? '');
            if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) !== 1) {
                throw new InvoiceNinjaException('A paid invoice is missing its billing date.');
            }
            $start = Carbon::parse($date, 'UTC')->startOfDay();
            if ($start->isFuture()) {
                continue;
            }
            $end = $subscription->interval === 'monthly' ? $start->addMonthNoOverflow() : $start->addYearNoOverflow();
            if ($paidUntil === null || $end->greaterThan($paidUntil)) {
                $paidUntil = $end;
                $paidInvoiceId = (string) $invoice['id'];
            }
        }

        $stopped = in_array((int) ($recurring['status_id'] ?? 0), [3, 4], true)
            || ! empty($recurring['is_deleted']) || ! empty($recurring['archived_at']);
        $status = match (true) {
            $stopped => 'cancelled',
            $paidUntil !== null && $paidUntil->isFuture() => 'active',
            $subscription->paid_until !== null && ($paidUntil === null || $paidUntil->lessThan($subscription->paid_until)) => 'review',
            $subscription->status === 'review' => 'review',
            $paidUntil !== null => 'past_due',
            default => 'pending',
        };

        // Do not clear a cancellation marker until the unpaid invoices have been
        // confirmed cancelled by cancel(). An operator-paused schedule alone
        // may still have an outstanding invoice or queued payment.
        $subscription->forceFill([
            'paid_until' => $paidUntil,
            'paid_invoice_id' => $paidInvoiceId,
            'status' => $status,
            'cancelled_at' => $stopped ? ($subscription->cancelled_at ?? now()) : null,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();
    }
}
