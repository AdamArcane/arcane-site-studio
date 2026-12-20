<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ninja_billing_account_id
 * @property string $reference
 * @property string $plan_id
 * @property string|null $recurring_id
 * @property string $interval
 * @property string $product_key
 * @property int $amount
 * @property string $status
 * @property Carbon|null $creation_attempted_at
 * @property Carbon|null $paid_until
 * @property string|null $paid_invoice_id
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $cancelled_at
 * @property string|null $sync_error
 * @property NinjaBillingAccount $account
 */
class NinjaSubscription extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['recurring_id', 'reference', 'paid_invoice_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'creation_attempted_at' => 'datetime',
            'paid_until' => 'datetime',
            'last_synced_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NinjaBillingAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(NinjaBillingAccount::class, 'ninja_billing_account_id');
    }

    public function valid(): bool
    {
        if ($this->paid_until === null) {
            return false;
        }

        if ($this->paid_until->isFuture()) {
            return true;
        }

        return in_array($this->status, ['active', 'past_due'], true)
            && $this->paid_until->copy()->addDays(max(0, min(30, (int) config('billing.ninja.grace_days'))))->isFuture();
    }

    public function pastDue(): bool
    {
        return $this->status === 'past_due';
    }
}
