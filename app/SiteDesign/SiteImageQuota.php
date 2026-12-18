<?php

namespace App\SiteDesign;

use App\Models\Site;

/**
 * How much image storage a website may use. Limits apply only while Plus is
 * for sale, so a self-hosted installation holds nothing back unless its
 * operator sets a limit.
 */
class SiteImageQuota
{
    /** Bytes the website may store, or null for no limit. */
    public static function limit(Site $site): ?int
    {
        $megabytes = (int) config('billing.storage.'.($site->hasPlusFeatures() ? 'plus' : 'free'));

        return $megabytes > 0 ? $megabytes * 1024 * 1024 : null;
    }

    /** Bytes of images stored, archived ones included until they are deleted. */
    public static function used(Site $site): int
    {
        return (int) $site->images()->sum('bytes');
    }

    /** @return array{used: int, limit: int|null} */
    public static function summary(Site $site): array
    {
        return ['used' => self::used($site), 'limit' => self::limit($site)];
    }

    public static function allows(Site $site, int $bytes): bool
    {
        $limit = self::limit($site);

        return $limit === null || self::used($site) + $bytes <= $limit;
    }
}
