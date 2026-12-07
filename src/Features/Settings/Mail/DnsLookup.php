<?php

namespace Tey\Kit\Features\Settings\Mail;

/** The DNS reads the sending-domain guide makes: a zone's nameservers and a name's TXT values. The kit binds SystemDnsLookup; tests bind a fake. */
interface DnsLookup
{
    /** @return list<string> the zone's NS hostnames, lowercased, or [] when it has none or the lookup fails */
    public function nameservers(string $domain): array;

    /** @return list<string> the name's TXT values, or [] when it has none or the lookup fails */
    public function txt(string $name): array;
}
