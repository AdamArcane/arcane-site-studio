<?php

namespace App\Jobs;

use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Models\NinjaSubscription;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ReconcileNinjaSubscription implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $subscriptionId) {}

    public function uniqueId(): string
    {
        return (string) $this->subscriptionId;
    }

    public function handle(InvoiceNinjaBilling $billing): void
    {
        $subscription = NinjaSubscription::query()->find($this->subscriptionId);
        if ($subscription === null || $subscription->recurring_id === null) {
            return;
        }

        Cache::lock('billing-user-'.$subscription->account->user_id, 300)->block(5, function () use ($subscription, $billing): void {
            $subscription = $subscription->fresh();
            if ($subscription === null) {
                return;
            }
            try {
                $billing->reconcile($subscription);
                // An abandoned, unpaid first checkout should not generate
                // new invoices indefinitely. A partially paid order is held for review.
                if ($subscription->cancelled_at === null && $subscription->status === 'pending'
                    && $subscription->creation_attempted_at?->lt(now()->subDays(2))) {
                    $billing->cancel($subscription);
                }
            } catch (InvoiceNinjaException $exception) {
                // Retain last confirmed coverage on a network/API failure.
                $subscription->forceFill(['sync_error' => $exception->getMessage()])->save();
            }
        });
    }
}
