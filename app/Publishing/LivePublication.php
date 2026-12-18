<?php

namespace App\Publishing;

use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SitePublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

class LivePublication
{
    /**
     * The website served on this request's host, which is either its hosted
     * subdomain or a domain its owner connected.
     *
     * @return array{Site, SitePublication}
     */
    public static function resolve(Request $request, bool $lock = false): array
    {
        $host = $request->getHost();
        $domain = PublishingHost::domain();
        abort_if($domain === null, 404);

        $query = Site::query()->whereNotNull('live_publication_id')
            ->whereNull('suspended_at')
            // Archived websites go offline but keep their live version for restoring.
            ->whereNull('archived_at')
            ->whereHas('user', fn (Builder $owner) => $owner->whereNull('suspended_at'));

        if (str_ends_with($host, '.'.$domain)) {
            $query->where('public_subdomain', substr($host, 0, -strlen('.'.$domain)));
        } else {
            $query->whereHas('domain', fn (Builder $match) => $match
                ->where('claimed_hostname', $host)->where('status', SiteDomain::ACTIVE));
        }

        $site = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        $publication = $site->publications()->findOrFail($site->live_publication_id);

        // A website that loses custom domains sends visitors to its hosted address.
        if (! str_ends_with($host, '.'.$domain) && ! $site->customDomainsAllowed()) {
            $hosted = $site->public_subdomain === null ? null : PublishingHost::url($site->public_subdomain);
            abort_if($hosted === null, 404);

            throw new HttpResponseException(redirect()->away($hosted.ltrim($request->getRequestUri(), '/')));
        }

        return [$site, $publication];
    }
}
