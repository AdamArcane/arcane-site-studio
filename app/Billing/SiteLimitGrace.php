<?php

namespace App\Billing;

use App\Billing\InvoiceNinja\InvoiceNinjaBilling;
use App\Mail\SiteLimitNotice;
use App\Models\NinjaBillingAccount;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * An account that ends up with more active websites than its plan allows,
 * usually because Plus lapsed, has a grace period to choose what stays. After
 * it, the other websites are archived: offline, with nothing deleted.
 */
class SiteLimitGrace
{
    public const DAYS = 30;

    /** Starts, clears, or ends the grace period for one account. */
    public static function review(User $user): void
    {
        if (! AccountPlan::enabled()) {
            return;
        }

        $notice = DB::transaction(function () use ($user): ?SiteLimitNotice {
            // Locked so this cannot interleave with creating or restoring a website.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $limit = AccountPlan::siteLimit($user);

            // Operators keep their own websites, such as public examples.
            if ($user->is_admin || AccountPlan::activeSites($user) <= $limit) {
                if ($user->site_limit_deadline !== null || $user->keep_site_id !== null) {
                    $user->forceFill(['site_limit_deadline' => null, 'keep_site_id' => null])->save();
                }

                return null;
            }

            // A plan that could not be confirmed must not take websites offline.
            if (self::unconfirmed($user)) {
                return null;
            }

            if ($user->site_limit_deadline === null) {
                $deadline = now()->addDays(self::DAYS);
                $user->forceFill(['site_limit_deadline' => $deadline])->save();

                return new SiteLimitNotice($deadline, self::ranked($user)->first()->name);
            }

            if ($user->site_limit_deadline->isFuture()) {
                return null;
            }

            $ranked = self::ranked($user);
            $archive = $ranked->slice($limit);
            $user->sites()->whereKey($archive->modelKeys())->update(['archived_at' => now()]);
            $user->forceFill(['site_limit_deadline' => null, 'keep_site_id' => null])->save();

            return new SiteLimitNotice(null, $ranked->first()->name);
        }, 3);

        if ($notice !== null) {
            Mail::to($user->email)->queue($notice);
        }
    }

    /**
     * Active websites in the order they are kept: the owner's choice, then
     * those not suspended, then the most recently published, then the newest.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Site>
     */
    public static function ranked(User $user): \Illuminate\Database\Eloquent\Collection
    {
        return $user->sites()->whereNull('archived_at')
            ->leftJoin('site_publications', 'site_publications.id', '=', 'sites.live_publication_id')
            ->orderByRaw('case when sites.id = ? then 0 else 1 end', [$user->keep_site_id])
            ->orderByRaw('case when sites.suspended_at is null then 0 else 1 end')
            ->orderByRaw('case when site_publications.created_at is null then 1 else 0 end')
            ->orderByDesc('site_publications.created_at')
            ->orderByDesc('sites.id')
            ->get(['sites.*']);
    }

    /**
     * Accounts that could need a change.
     *
     * @return Collection<array-key, mixed>
     */
    public static function candidates(): Collection
    {
        return User::query()
            ->whereNotNull('site_limit_deadline')
            ->orWhereIn('id', Site::query()->select('user_id')->whereNull('archived_at')->groupBy('user_id')->havingRaw('count(*) > 1'))
            ->pluck('id');
    }

    private static function unconfirmed(User $user): bool
    {
        return InvoiceNinjaBilling::selected()
            && NinjaBillingAccount::query()->where('user_id', $user->id)->whereNotNull('sync_error')->exists();
    }
}
