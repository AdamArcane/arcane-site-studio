<?php

namespace App\Billing;

use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How many AI requests a website may make while Plus is for sale. A request is
 * reserved when it is queued, counted when its proposal is ready, and released
 * when it fails.
 */
class AiAllowance
{
    public const GENERATION = 'generation';

    public const EDIT = 'edit';

    public const REWRITE = 'rewrite';

    public const MESSAGE = 'message';

    private const TABLE = 'ai_allowance_uses';

    /**
     * What is left for a website, or null when nothing limits it.
     *
     * @return array{plan: 'free'|'plus', limit: int, remaining: int, resetsAt: string|null}|null
     */
    public static function for(Site $site, string $kind): ?array
    {
        if (! Billing::selling()) {
            return null;
        }
        $plan = AccountPlan::enabled() ? AccountPlan::for($site->user) : ($site->hasPlus() ? 'plus' : 'free');
        $limit = (int) config("billing.ai.{$plan}.{$kind}");

        return [
            'plan' => $plan,
            'limit' => $limit,
            'remaining' => max(0, $limit - self::counted($site, $plan, $kind)->count()),
            'resetsAt' => $plan === 'plus' ? now()->utc()->startOfMonth()->addMonth()->toIso8601String() : null,
        ];
    }

    /**
     * Hold one request. Call inside the transaction that queues it.
     *
     * @throws ValidationException when the allowance is used up
     */
    public static function reserve(Site $site, string $kind, string $requestKey, string $field): void
    {
        if (! Billing::selling()) {
            return;
        }
        // Serializes requests from one account, including across its websites.
        User::query()->whereKey($site->user_id)->lockForUpdate()->firstOrFail();

        $plan = AccountPlan::enabled() ? AccountPlan::for($site->user) : ($site->hasPlus() ? 'plus' : 'free');
        // A locking read sees requests committed since this transaction began.
        if (self::counted($site, $plan, $kind)->lockForUpdate()->count() >= (int) config("billing.ai.{$plan}.{$kind}")) {
            $what = match ($kind) {
                self::GENERATION => 'AI page generations',
                self::EDIT => 'AI page edits',
                self::MESSAGE => 'AI assistant messages',
                default => 'AI text suggestions',
            };

            throw ValidationException::withMessages([$field => $plan === 'plus'
                ? (AccountPlan::enabled() ? "Your account has used its {$what} for this month." : "This website has used its {$what} for this month.")
                : "Your account has used its free {$what}. Plus adds a monthly allowance."]);
        }

        DB::table(self::TABLE)->insert([
            'user_id' => $site->user_id,
            'site_id' => $site->getKey(),
            'source' => $plan,
            'kind' => $kind,
            'request_key' => $requestKey,
            'created_at' => now(),
        ]);
    }

    public static function settle(int $siteId, string $kind, string $requestKey): void
    {
        self::request($siteId, $kind, $requestKey)->update(['used_at' => now()]);
    }

    public static function release(int $siteId, string $kind, string $requestKey): void
    {
        self::request($siteId, $kind, $requestKey)->whereNull('used_at')->delete();
    }

    private static function request(int $siteId, string $kind, string $requestKey): Builder
    {
        return DB::table(self::TABLE)->where(['site_id' => $siteId, 'kind' => $kind, 'request_key' => $requestKey]);
    }

    private static function counted(Site $site, string $plan, string $kind): Builder
    {
        return DB::table(self::TABLE)
            ->where('source', $plan)
            ->where('kind', $kind)
            // A request abandoned mid-queue, such as one for a deleted page, expires.
            ->where(fn (Builder $query) => $query->whereNotNull('used_at')->orWhere('created_at', '>', now()->subDay()))
            ->when(
                $plan === 'plus',
                fn (Builder $query) => $query->where(AccountPlan::enabled() ? 'user_id' : 'site_id', AccountPlan::enabled() ? $site->user_id : $site->getKey())
                    ->where('created_at', '>=', now()->utc()->startOfMonth()),
                fn (Builder $query) => $query->where('user_id', $site->user_id),
            );
    }
}
