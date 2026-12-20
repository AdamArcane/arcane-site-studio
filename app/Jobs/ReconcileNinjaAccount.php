<?php

namespace App\Jobs;

use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Billing\InvoiceNinja\InvoiceNinjaException;
use App\Models\NinjaBillingAccount;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ReconcileNinjaAccount implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $accountId) {}

    public function uniqueId(): string
    {
        return (string) $this->accountId;
    }

    public function handle(InvoiceNinjaBilling $billing): void
    {
        $account = NinjaBillingAccount::query()->find($this->accountId);
        if ($account === null || ! InvoiceNinjaBilling::configured() || $account->client_id === null) {
            return;
        }

        Cache::lock('billing-user-'.$account->user_id, 300)->block(5, function () use ($account, $billing): void {
            try {
                $billing->syncAccount($account);
                $account->forceFill(['sync_error' => null])->save();
            } catch (InvoiceNinjaException $exception) {
                $account->forceFill(['sync_error' => $exception->getMessage()])->save();
            }
        });
    }
}
