<?php

namespace App\Publishing;

use App\Models\Site;
use App\Models\SitePublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class LivePublication
{
    /** @return array{Site, SitePublication} */
    public static function resolve(Request $request, string $subdomain, bool $lock = false): array
    {
        $domain = PublishingHost::domain();
        abort_unless($domain !== null && $request->getHost() === $subdomain.'.'.$domain, 404);

        $query = Site::query()->where('public_subdomain', $subdomain)->whereNotNull('live_publication_id')
            ->whereNull('suspended_at')
            ->whereHas('user', fn (Builder $owner) => $owner->whereNull('suspended_at'));
        $site = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        $publication = $site->publications()->findOrFail($site->live_publication_id);

        return [$site, $publication];
    }
}
