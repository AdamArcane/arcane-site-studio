<?php

namespace App\Publishing\Domains;

class DnsLookup
{
    /** @return list<string> */
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        return array_map(
            static fn (array $record): string => trim((string) ($record['txt'] ?? '')),
            $records ?: [],
        );
    }

    /** @return list<string> IPv4 and IPv6 addresses the name resolves to. */
    public function addresses(string $name): array
    {
        $records = @dns_get_record($name, DNS_A | DNS_AAAA);

        return array_values(array_filter(array_map(
            static fn (array $record): string => (string) ($record['ip'] ?? $record['ipv6'] ?? ''),
            $records ?: [],
        )));
    }
}
