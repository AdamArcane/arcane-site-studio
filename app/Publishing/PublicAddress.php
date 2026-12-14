<?php

namespace App\Publishing;

use App\Models\Site;
use App\Models\SiteDomain;

/** Where visitors reach a website: its connected domain, or else its hosted subdomain. */
class PublicAddress
{
    public static function for(Site $site): ?string
    {
        $domain = CustomDomains::enabled() && $site->customDomainsAllowed() ? $site->domain : null;

        if ($domain?->status === SiteDomain::ACTIVE) {
            return PublishingHost::origin($domain->hostname).'/';
        }

        return $site->public_subdomain === null ? null : PublishingHost::url($site->public_subdomain);
    }
}
