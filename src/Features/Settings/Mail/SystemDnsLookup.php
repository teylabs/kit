<?php

namespace Tey\Kit\Features\Settings\Mail;

/** DnsLookup through PHP's resolver. A failed lookup reads as no records: the guide then falls back to its generic steps. */
final class SystemDnsLookup implements DnsLookup
{
    public function nameservers(string $domain): array
    {
        $records = @dns_get_record($domain, DNS_NS) ?: [];

        return array_values(array_unique(array_map(fn (array $r): string => strtolower(rtrim((string) ($r['target'] ?? ''), '.')), array_filter($records, fn (array $r): bool => ($r['type'] ?? '') === 'NS'))));
    }

    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT) ?: [];

        return array_values(array_map(fn (array $r): string => (string) ($r['txt'] ?? implode('', (array) ($r['entries'] ?? []))), array_filter($records, fn (array $r): bool => ($r['type'] ?? '') === 'TXT')));
    }
}
