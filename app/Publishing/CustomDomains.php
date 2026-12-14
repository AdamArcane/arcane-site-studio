<?php

namespace App\Publishing;

use App\Jobs\RemoveCustomHostname;
use App\Models\SiteDomain;

class CustomDomains
{
    /** Ownership of a domain is proven with a TXT record at this label. */
    public const TXT_LABEL = '_arcane-verify';

    /** The hostname owners point their DNS at, or null when custom domains are off. */
    public static function target(): ?string
    {
        $target = rtrim(strtolower(trim((string) config('publishing.custom_domain_target'))), '.');

        return $target !== '' && PublishingHost::domain() !== null ? $target : null;
    }

    public static function enabled(): bool
    {
        return self::target() !== null;
    }

    /** Turn what an owner typed into a hostname, or null when it cannot be one. */
    public static function normalize(string $input): ?string
    {
        $host = strtolower(trim($input));
        $host = preg_replace('#^https?://#', '', $host) ?? '';
        $host = rtrim(explode('/', $host, 2)[0], '.');
        $labels = '(?:'.PublishingHost::LABEL.'\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})';

        return strlen($host) <= 253 && preg_match('/^'.$labels.'$/D', $host) === 1 ? $host : null;
    }

    /** Hostnames this installation uses itself. */
    public static function isReserved(string $host): bool
    {
        return PublishingHost::isCustomerHost($host)
            || $host === PublishingHost::dashboard()
            || $host === self::target();
    }

    /**
     * Read before deleting websites: the database removes their domain rows.
     *
     * @param  list<int>  $siteIds
     * @return list<string>
     */
    public static function providerIds(array $siteIds): array
    {
        return array_values(SiteDomain::query()->whereIn('site_id', $siteIds)->whereNotNull('provider_id')
            ->pluck('provider_id')->map(strval(...))->all());
    }

    /** @param list<string> $providerIds */
    public static function release(array $providerIds): void
    {
        foreach ($providerIds as $providerId) {
            RemoveCustomHostname::dispatch($providerId);
        }
    }
}
