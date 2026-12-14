<?php

namespace App\Publishing\Domains;

/** The operator's web server or proxy issues certificates itself. */
class ManualDomainProvider implements DomainProvider
{
    public function add(string $hostname): ?string
    {
        return null;
    }

    public function ready(?string $providerId): bool
    {
        return true;
    }

    public function remove(string $providerId): void {}
}
