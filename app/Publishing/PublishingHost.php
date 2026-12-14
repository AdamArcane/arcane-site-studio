<?php

namespace App\Publishing;

class PublishingHost
{
    public const LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

    public static function domain(): ?string
    {
        $domain = strtolower(trim((string) config('publishing.domain')));
        $pattern = '/^(?:'.self::LABEL.'\.)+'.self::LABEL.'$/D';

        if (strlen($domain) > 189 || ! preg_match($pattern, $domain) || self::dashboard() === $domain) {
            return null;
        }

        return $domain;
    }

    public static function isCustomerHost(string $host): bool
    {
        $domain = self::domain();
        $host = rtrim(strtolower($host), '.');

        return $domain !== null && $host !== self::dashboard()
            && ($host === $domain || str_ends_with($host, '.'.$domain));
    }

    public static function routeLabel(string $domain): string
    {
        $reserved = self::reservedLabels($domain);

        return $reserved === [] ? self::LABEL : '(?!(?:'.implode('|', $reserved).')\.)'.self::LABEL;
    }

    public static function url(string $subdomain): ?string
    {
        $domain = self::domain();
        if ($domain === null || in_array($subdomain, self::reservedLabels($domain), true)) {
            return null;
        }

        return self::origin("{$subdomain}.{$domain}").'/';
    }

    /** The scheme, host, and port visitors use to reach a host served by this application. */
    public static function origin(string $host): string
    {
        $parts = parse_url((string) config('app.url'));
        $scheme = ($parts['scheme'] ?? null) === 'https' ? 'https' : 'http';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    public static function dashboard(): string
    {
        return rtrim(strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), '.');
    }

    /** @return list<string> */
    private static function reservedLabels(string $domain): array
    {
        $labels = explode(',', strtolower((string) config('publishing.reserved_subdomains')));
        $suffix = '.'.$domain;
        // No website may take the dashboard's name or the custom domain target's.
        $target = rtrim(strtolower((string) config('publishing.custom_domain_target')), '.');
        foreach ([self::dashboard(), $target] as $host) {
            if (str_ends_with($host, $suffix)) {
                $labels[] = substr($host, 0, -strlen($suffix));
            }
        }

        return array_values(array_filter(
            array_map(trim(...), $labels),
            static fn (string $label): bool => preg_match('/^'.self::LABEL.'$/D', $label) === 1,
        ));
    }
}
