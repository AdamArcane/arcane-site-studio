<?php

namespace App\Analytics;

use App\Models\Site;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cookie-free visit counts. A page view adds to daily totals for the website, its page, and the
 * site that sent the visitor. Nothing identifies a visitor: the address and browser are mixed
 * with a daily salt into a hash that only tells that day's visitors apart, and the hash is
 * deleted after a day. Only whole page views are counted, so a visitor with scripts off counts.
 */
class Analytics
{
    public const RANGES = [7, 30, 90, 365];

    /** Referring hosts one website can add in a day. The rest count as "other". */
    private const MAX_REFERRERS = 100;

    private const BOTS = '/bot|crawl|spider|slurp|preview|fetch|monitor|check|scan|headless|lighthouse|curl|wget|python|java|go-http|httpclient|axios|node|libwww|facebookexternalhit|embedly|whatsapp|telegram|discord|slack/i';

    public static function enabled(): bool
    {
        return (bool) config('analytics.enabled');
    }

    /** Days of history this website's owner can see. */
    public static function visibleDays(Site $site): int
    {
        return max(1, $site->hasPlusFeatures() ? self::keptDays() : min(self::keptDays(), (int) config('analytics.free_days')));
    }

    /** Days kept, which is the longest anyone can see. */
    public static function keptDays(): int
    {
        return max(1, (int) config('analytics.plus_days') ?: 365);
    }

    /** Counts a page view of a published page. Never throws: a failed count must not fail the page. */
    public static function record(Request $request, Site $site, string $path): void
    {
        try {
            if (! self::enabled() || ! self::countable($request)) {
                return;
            }
            self::count($site, $path, self::referrer($request), self::visitorHash($request, $site));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** A real visitor opening the page: not a crawler, a link preview, or a browser prefetching. */
    public static function countable(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }
        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent) === 1) {
            return false;
        }
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? ''));

        return ! str_contains($purpose, 'prefetch') && ! str_contains($purpose, 'prerender');
    }

    /** The host the visitor came from, without its path or query. Null when direct or the website itself. */
    public static function referrer(Request $request): ?string
    {
        $host = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
        if (! is_string($host)) {
            return null;
        }
        $host = preg_replace('/^www\./', '', strtolower(rtrim($host, '.'))) ?? '';
        $own = preg_replace('/^www\./', '', strtolower($request->getHost())) ?? '';

        if ($host === '' || $host === $own || strlen($host) > 100 || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            return null;
        }

        return $host;
    }

    private static function visitorHash(Request $request, Site $site): string
    {
        $header = config('analytics.ip_header');
        $address = is_string($header) && $header !== '' ? ($request->header($header) ?? $request->ip()) : $request->ip();

        return substr(hash_hmac('sha256', implode('|', [self::today(), $site->id, $address, $request->userAgent()]), (string) config('app.key')), 0, 32);
    }

    private static function count(Site $site, string $path, ?string $referrer, string $hash): void
    {
        $day = self::today();
        $new = DB::table('analytics_visitors')->insertOrIgnore(['site_id' => $site->id, 'day' => $day, 'hash' => $hash]);

        DB::table('analytics_days')->upsert(
            [['site_id' => $site->id, 'day' => $day, 'views' => 1, 'visitors' => $new]],
            ['site_id', 'day'],
            ['views' => DB::raw('views + 1'), 'visitors' => DB::raw($new > 0 ? 'visitors + 1' : 'visitors + 0')],
        );

        self::bump($site, $day, 'page', $path);

        if ($referrer !== null) {
            $known = DB::table('analytics_breakdowns')->where(['site_id' => $site->id, 'day' => $day, 'kind' => 'referrer', 'value' => $referrer])->exists();
            $crowded = ! $known && DB::table('analytics_breakdowns')->where(['site_id' => $site->id, 'day' => $day, 'kind' => 'referrer'])->count() >= self::MAX_REFERRERS;
            self::bump($site, $day, 'referrer', $crowded ? 'other' : $referrer);
        }
    }

    private static function bump(Site $site, string $day, string $kind, string $value): void
    {
        DB::table('analytics_breakdowns')->upsert(
            [['site_id' => $site->id, 'day' => $day, 'kind' => $kind, 'value' => mb_substr($value, 0, 191), 'views' => 1]],
            ['site_id', 'day', 'kind', 'value'],
            ['views' => DB::raw('views + 1')],
        );
    }

    /**
     * Totals, a value for every day in the window, and the top pages and referrers.
     *
     * @return array{days: list<array{day: string, views: int, visitors: int}>, views: int, visitors: int, pages: list<array{value: string, views: int}>, referrers: list<array{value: string, views: int}>, direct: int}
     */
    public static function report(Site $site, int $days): array
    {
        $start = CarbonImmutable::now('UTC')->subDays($days - 1)->startOfDay();
        $from = $start->toDateString();

        $totals = DB::table('analytics_days')->where('site_id', $site->id)->where('day', '>=', $from)
            ->get(['day', 'views', 'visitors'])->keyBy(fn (object $row) => substr((string) $row->day, 0, 10));

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $start->addDays($i)->toDateString();
            $series[] = ['day' => $day, 'views' => (int) ($totals[$day]->views ?? 0), 'visitors' => (int) ($totals[$day]->visitors ?? 0)];
        }

        $top = fn (string $kind) => array_values(DB::table('analytics_breakdowns')
            ->where(['site_id' => $site->id, 'kind' => $kind])->where('day', '>=', $from)
            ->groupBy('value')->selectRaw('value, SUM(views) as views')->orderByDesc('views')->orderBy('value')->limit(10)->get()
            ->map(fn (object $row) => ['value' => (string) $row->value, 'views' => (int) $row->views])->all());

        $views = array_sum(array_column($series, 'views'));
        $referred = (int) DB::table('analytics_breakdowns')->where(['site_id' => $site->id, 'kind' => 'referrer'])->where('day', '>=', $from)->sum('views');

        return [
            'days' => $series,
            'views' => $views,
            'visitors' => array_sum(array_column($series, 'visitors')),
            'pages' => $top('page'),
            'referrers' => $top('referrer'),
            'direct' => max(0, $views - $referred),
        ];
    }

    /** Drops counts older than the longest history and the hashes of earlier days. */
    public static function prune(): void
    {
        $today = self::today();
        $oldest = CarbonImmutable::now('UTC')->subDays(self::keptDays())->toDateString();

        DB::table('analytics_visitors')->where('day', '<', $today)->delete();
        DB::table('analytics_days')->where('day', '<', $oldest)->delete();
        DB::table('analytics_breakdowns')->where('day', '<', $oldest)->delete();
    }

    private static function today(): string
    {
        return CarbonImmutable::now('UTC')->toDateString();
    }
}
