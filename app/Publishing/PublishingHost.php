<?php

namespace App\Publishing;

class PublishingHost
{
    public const LABEL = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

    public static function domain(): ?string
    {
        $domain = strtolower(trim((string) config('publishing.domain')));
        $dashboard = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $pattern = '/^(?:'.self::LABEL.'\.)+'.self::LABEL.'$/D';

        if (strlen($domain) > 189 || ! preg_match($pattern, $domain) || self::matches($dashboard, $domain)) {
            return null;
        }

        return $domain;
    }

    public static function isCustomerHost(string $host): bool
    {
        $domain = self::domain();

        return $domain !== null && self::matches(rtrim(strtolower($host), '.'), $domain);
    }

    public static function url(string $subdomain): ?string
    {
        $domain = self::domain();
        if ($domain === null) {
            return null;
        }

        $parts = parse_url((string) config('app.url'));
        $scheme = ($parts['scheme'] ?? null) === 'https' ? 'https' : 'http';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$subdomain}.{$domain}{$port}/";
    }

    private static function matches(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }
}
