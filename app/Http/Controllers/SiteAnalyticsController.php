<?php

namespace App\Http\Controllers;

use App\Analytics\Analytics;
use App\Billing\Billing;
use App\Models\Site;
use App\Publishing\PublicAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SiteAnalyticsController extends Controller
{
    public function show(Request $request, Site $site): Response
    {
        Gate::authorize('view', $site);

        $visible = Analytics::visibleDays($site);
        $ranges = array_values(array_filter(Analytics::RANGES, fn (int $days) => $days <= $visible)) ?: [$visible];
        $range = (int) $request->query('range', 30);
        // An unknown or too-long range falls back to the longest one this website can see.
        $range = in_array($range, $ranges, true) ? $range : (in_array(30, $ranges, true) ? 30 : max($ranges));

        return Inertia::render('sites/analytics', [
            'site' => $site->only('id', 'name'),
            'enabled' => Analytics::enabled(),
            'range' => $range,
            'ranges' => $ranges,
            'longer' => Analytics::keptDays() > $visible && Billing::offersUpgrade($site),
            'published' => $site->live_publication_id !== null && $site->archived_at === null,
            'address' => PublicAddress::for($site),
            'report' => Analytics::enabled() ? Analytics::report($site, $range) : null,
        ]);
    }
}
