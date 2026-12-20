<?php

namespace App\Billing;

use App\Models\User;

/** Hosted account entitlements, independent of the payment provider. */
class AccountPlan
{
    public static function enabled(): bool
    {
        return (bool) config('billing.account_plans');
    }

    /** @return 'free'|'plus' */
    public static function for(User $user): string
    {
        return $user->account_plan === 'plus' && $user->account_plan_ends_at?->isFuture()
            ? 'plus'
            : 'free';
    }

    public static function siteLimit(User $user): int
    {
        return self::for($user) === 'plus' ? 3 : 1;
    }

    public static function activeSites(User $user): int
    {
        return $user->sites()->whereNull('archived_at')->count();
    }
}
