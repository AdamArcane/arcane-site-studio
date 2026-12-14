<?php

namespace App\Publishing\Domains;

/** Gets HTTPS working for a hostname whose ownership has been proven. */
interface DomainProvider
{
    /** Register the hostname and return the provider's identifier, if it has one. */
    public function add(string $hostname): ?string;

    /** Whether the provider is ready to serve the hostname over HTTPS. */
    public function ready(?string $providerId): bool;

    public function remove(string $providerId): void;
}
