<?php

namespace App\Billing\InvoiceNinja;

use App\Models\NinjaBillingAccount;
use App\Models\NinjaSubscription;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Invoice Ninja owns the money and schedule. Studio owns website entitlements.
 * All external writes must run while holding the same billing-user lock.
 */
class InvoiceNinjaBilling
{
    public function __construct(private InvoiceNinjaApi $api) {}

    public static function selected(): bool
    {
        return config('billing.provider') === 'invoice_ninja';
    }

    public static function configured(): bool
    {
        return (string) config('billing.ninja.url') !== ''
            && (string) config('billing.ninja.token') !== ''
            && (string) config('billing.ninja.portal_url') !== '';
    }

    public static function acceptingOrders(): bool
    {
        return self::selected() && self::configured()
            && (bool) config('billing.ninja.checkout_enabled')
            && strlen((string) config('billing.ninja.webhook_token')) >= 32;
    }

    /** @return array<string, string> */
    public static function productIds(): array
    {
        return array_filter(array_map(strval(...), (array) config('billing.ninja.products')), fn (string $id) => $id !== '');
    }

    /** @return array<string, array{amount: int, currency: string}> */
    public function prices(): array
    {
        if (! self::acceptingOrders()) {
            return [];
        }

        $prices = [];
        foreach (self::productIds() as $interval => $id) {
            try {
                $product = Cache::remember('ninja.product.'.hash('sha256', (string) config('billing.ninja.url').$id), now()->addMinutes(5), fn () => $this->product($id));
                $prices[$interval] = ['amount' => $product['amount'], 'currency' => 'usd'];
            } catch (InvoiceNinjaException) {
                // Do not show a price we cannot confirm.
            }
        }

        return $prices;
    }

    /** @return array{key: string, amount: int, line: array<string, mixed>} */
    private function product(string $id): array
    {
        $product = $this->api->item('GET', 'products/'.$this->api->id($id));
        $key = (string) ($product['product_key'] ?? '');
        $cost = $product['cost'] ?? null;
        if ($product['id'] !== $id || $key === '' || ! is_numeric($cost) || (float) $cost <= 0
            || ! empty($product['is_deleted']) || ! empty($product['archived_at'])) {
            throw new InvoiceNinjaException('This billing product is unavailable.');
        }
        $amount = (int) round((float) $cost * 100);
        $line = ['product_key' => $key, 'cost' => $amount / 100, 'quantity' => 1];
        foreach (['tax_name1', 'tax_name2', 'tax_name3', 'tax_rate1', 'tax_rate2', 'tax_rate3', 'tax_id'] as $field) {
            if (isset($product[$field])) {
                $line[$field] = $product[$field];
            }
        }

        return ['key' => $key, 'amount' => $amount, 'line' => $line];
    }

    public static function latest(Site $site): ?NinjaSubscription
    {
        return NinjaSubscription::query()->where('site_id', $site->id)->latest('id')->first();
    }

    public static function hasOpen(Site $site): bool
    {
        $subscription = self::latest($site);

        return $subscription !== null && ($subscription->cancelled_at === null || $subscription->valid());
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

    private function account(User $user): NinjaBillingAccount
    {
        $account = NinjaBillingAccount::query()->firstOrCreate(['user_id' => $user->id], ['reference' => 'AS-'.Str::ulid()]);
        if ($account->client_id !== null) {
            $this->contact($user, $account);

            return $account;
        }
        if ($user->email_verified_at === null) {
            throw new InvoiceNinjaException('Verify your email before purchasing.');
        }
        $matches = $this->api->all('clients', ['email' => $user->email, 'status' => 'active,archived,deleted']);
        if ($matches !== []) {
            // Recover a create with a lost response, but never silently link an existing
            // Arcane Tech client (its portal may contain confidential invoices).
            if (count($matches) !== 1 || ($matches[0]['private_notes'] ?? '') !== $account->reference) {
                throw new InvoiceNinjaException('An existing billing account needs to be linked by support.');
            }
            $client = $matches[0];
        } else {
            if ($account->creation_attempted_at !== null) {
                throw new InvoiceNinjaException('A previous client creation needs review before retrying.');
            }
            $account->forceFill(['creation_attempted_at' => now()])->save();
            $client = $this->api->item('POST', 'clients', [
                'name' => $user->name,
                'private_notes' => $account->reference,
                'settings' => ['currency_id' => (string) config('billing.ninja.usd_currency_id')],
                'contacts' => [['first_name' => $user->name, 'email' => $user->email, 'is_primary' => true, 'send_email' => true]],
            ]);
        }

        $this->link($user, (string) $client['id']);

        return $account->fresh() ?? $account;
    }

    /** Operator-only linking; both the contact and the verified Studio email must match. */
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

    public function checkout(Site $site, string $productId): ?string
    {
        if (! self::acceptingOrders()) {
            throw new InvoiceNinjaException('Billing is not accepting orders right now.');
        }
        $site = Site::query()->findOrFail($site->id);
        $user = $site->user;
        if ($site->isSuspended() || $site->archived_at !== null || $site->custom_domains_enabled) {
            throw new InvoiceNinjaException('This website cannot be upgraded.');
        }
        // A legacy Stripe customer requires an operator to verify the old
        // sessions and subscriptions before cutover. Never risk double billing.
        if ($user->stripe_id !== null || $user->subscriptions()->exists()) {
            throw new InvoiceNinjaException('This account needs its previous Stripe billing reviewed before the switch.');
        }
        $interval = array_search($productId, self::productIds(), true);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            throw new InvoiceNinjaException('This billing interval is unavailable.');
        }
        $subscription = self::latest($site);
        if ($subscription?->valid()) {
            return null;
        }
        $account = $this->account($user);
        $contact = $this->contact($user, $account);
        $product = $this->product($productId);

        if ($subscription?->cancelled_at !== null && $subscription->recurring_id !== null) {
            $this->reconcile($subscription);
            $subscription->refresh();
            if ($subscription->cancelled_at === null || $subscription->valid()) {
                throw new InvoiceNinjaException('The previous subscription still needs review.');
            }
        }
        if ($subscription === null || $subscription->cancelled_at !== null) {
            $subscription = NinjaSubscription::query()->create([
                'site_id' => $site->id,
                'ninja_billing_account_id' => $account->id,
                'reference' => 'AS-'.Str::ulid(),
                'interval' => $interval,
                'product_key' => $product['key'],
                'amount' => $product['amount'],
                'status' => 'pending',
            ]);
        }
        if ($subscription->interval !== $interval || $subscription->product_key !== $product['key'] || $subscription->amount !== $product['amount']) {
            throw new InvoiceNinjaException('An existing order has different terms. Cancel it before starting another.');
        }

        if ($subscription->recurring_id === null) {
            $matches = $this->api->all('recurring_invoices', ['number' => $subscription->reference, 'client_id' => $account->client_id, 'status' => 'active,archived,deleted']);
            if (count($matches) > 1) {
                throw new InvoiceNinjaException('More than one recurring invoice matches this order. Contact support.');
            }
            if ($matches !== []) {
                $recurring = $matches[0];
            } else {
                if ($subscription->creation_attempted_at !== null) {
                    throw new InvoiceNinjaException('The previous checkout is awaiting review. No second order was created.');
                }

                // Persist before POST: a timeout must not cause a second purchase.
                $subscription->forceFill(['creation_attempted_at' => now()])->save();
                $recurring = $this->api->item('POST', 'recurring_invoices', [
                    'client_id' => $account->client_id,
                    'number' => $subscription->reference,
                    'po_number' => $subscription->reference,
                    'line_items' => [array_merge($product['line'], ['notes' => 'Arcane Sites Plus: '.$site->getAttribute('name')])],
                    'frequency_id' => $interval === 'monthly' ? 5 : 10,
                    'next_send_date' => today('UTC')->toDateString(),
                    'remaining_cycles' => -1,
                    'auto_bill' => 'optin',
                    'invitations' => [['client_contact_id' => (string) $contact['id']]],
                ]);
            }
            $this->assertRecurring($subscription, $recurring);
            $subscription->forceFill(['recurring_id' => (string) $recurring['id']])->save();
        }

        $recurring = $this->recurring($subscription);
        $invoices = $this->invoices($subscription);
        if ($invoices === [] && (int) ($recurring['status_id'] ?? 0) === 1) {
            if (($recurring['auto_bill'] ?? null) !== 'optin' || ! empty($recurring['auto_bill_enabled'])) {
                throw new InvoiceNinjaException('The first invoice is not configured for explicit payment opt-in.');
            }
            // The fork's send_now action only generates the first invoice while draft.
            // A second call after a lost response cannot generate another invoice.
            $this->api->item('PUT', 'recurring_invoices/'.$this->api->id((string) $subscription->recurring_id).'?send_now=true', [
                'auto_bill' => 'optin',
                'next_send_date' => today('UTC')->toDateString(),
            ]);
            $invoices = $this->invoices($subscription);
        }
        if (count($invoices) !== 1) {
            throw new InvoiceNinjaException('The purchase is awaiting reconciliation. Check Plan and billing shortly.');
        }
        $invoice = $invoices[0];
        if ($this->paid($subscription, $invoice)) {
            $this->reconcile($subscription);

            return route('billing.edit', ['checkout' => $site->id]);
        }
        if (! in_array((int) ($invoice['status_id'] ?? 0), [1, 2, 3], true) || ! empty($invoice['is_deleted'])) {
            throw new InvoiceNinjaException('The first invoice is no longer payable. Contact support.');
        }
        $invitations = $invoice['invitations'] ?? [];
        if (is_array($invitations)) {
            foreach ($invitations as $invitation) {
                if (is_array($invitation) && ($invitation['client_contact_id'] ?? null) === $account->contact_id
                    && empty($invitation['archived_at'])) {
                    return $this->api->portalLink((string) ($invitation['link'] ?? ''));
                }
            }
        }

        throw new InvoiceNinjaException('The first invoice has no verified contact invitation.');
    }

    public function portal(User $user): string
    {
        $account = NinjaBillingAccount::query()->where('user_id', $user->id)->firstOrFail();
        $contact = $this->contact($user, $account);

        return $this->api->portalLink((string) ($contact['link'] ?? ''));
    }

    /** @param  array<string, mixed>  $recurring */
    private function assertRecurring(NinjaSubscription $subscription, array $recurring): void
    {
        if (($recurring['client_id'] ?? null) !== $subscription->account->client_id
            || ($recurring['po_number'] ?? null) !== $subscription->reference
            || ($recurring['number'] ?? null) !== $subscription->reference
            || (int) ($recurring['frequency_id'] ?? 0) !== ($subscription->interval === 'monthly' ? 5 : 10)
            || ($subscription->recurring_id !== null && ($recurring['id'] ?? null) !== $subscription->recurring_id)) {
            throw new InvoiceNinjaException('The recurring invoice does not match the Studio order.');
        }
    }

    /** @return array<string, mixed> */
    private function recurring(NinjaSubscription $subscription): array
    {
        if ($subscription->recurring_id === null) {
            throw new InvoiceNinjaException('The recurring invoice is not linked.');
        }
        $recurring = $this->api->item('GET', 'recurring_invoices/'.$this->api->id($subscription->recurring_id));
        $this->assertRecurring($subscription, $recurring);

        return $recurring;
    }

    /** @return list<array<string, mixed>> */
    private function invoices(NinjaSubscription $subscription): array
    {
        if ($subscription->recurring_id === null) {
            throw new InvoiceNinjaException('The recurring invoice is not linked.');
        }
        $records = $this->api->all('invoices', [
            'client_id' => $subscription->account->client_id,
            'filter' => $subscription->reference,
            'status' => 'active,archived,deleted',
        ]);

        return array_values(array_filter($records, fn (array $invoice): bool => ($invoice['recurring_id'] ?? null) === $subscription->recurring_id
            && ($invoice['client_id'] ?? null) === $subscription->account->client_id
            && ($invoice['po_number'] ?? null) === $subscription->reference));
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
            && ($invoice['po_number'] ?? null) === $subscription->reference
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
                || ($previous['po_number'] ?? null) !== $subscription->reference) {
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
            'cancelled_at' => $stopped ? $subscription->cancelled_at : null,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->save();
    }

    /** Stop future charges and confirm all outstanding invoices are no longer payable. */
    public function cancel(NinjaSubscription $subscription): void
    {
        if ($subscription->recurring_id === null && $subscription->cancelled_at !== null) {
            return;
        }
        if ($subscription->recurring_id === null) {
            // A durable create-attempt may have created a remote entity.
            if ($subscription->creation_attempted_at !== null) {
                throw new InvoiceNinjaException('The pending order needs manual review before it can be cancelled.');
            }
            $subscription->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

            return;
        }

        $recurring = $this->recurring($subscription);
        if (! in_array((int) ($recurring['status_id'] ?? 0), [3, 4], true) && empty($recurring['is_deleted'])) {
            $this->api->request('POST', 'recurring_invoices/bulk', ['ids' => [$subscription->recurring_id], 'action' => 'stop']);
        }
        $recurring = $this->recurring($subscription);
        if (! in_array((int) ($recurring['status_id'] ?? 0), [3, 4], true) && empty($recurring['is_deleted'])) {
            throw new InvoiceNinjaException('Invoice Ninja has not confirmed the cancellation.');
        }
        foreach ($this->invoices($subscription) as $invoice) {
            if (in_array((int) ($invoice['status_id'] ?? 0), [1, 2, 3], true) && empty($invoice['is_deleted'])) {
                if ((float) ($invoice['paid_to_date'] ?? 0) > 0) {
                    throw new InvoiceNinjaException('A partially paid invoice needs operator review.');
                }
                $this->api->item('PUT', 'invoices/'.$this->api->id((string) $invoice['id']).'?cancel=true', ['paid_to_date' => 0]);
            }
        }
        foreach ($this->invoices($subscription) as $invoice) {
            if (in_array((int) ($invoice['status_id'] ?? 0), [1, 2, 3], true) && empty($invoice['is_deleted'])) {
                throw new InvoiceNinjaException('Invoice Ninja has not confirmed all unpaid invoices are cancelled.');
            }
        }
        $this->reconcile($subscription);
        $subscription->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
    }
}
