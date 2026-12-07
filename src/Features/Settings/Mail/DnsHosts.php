<?php

namespace Tey\Kit\Features\Settings\Mail;

use Illuminate\Support\Facades\Cache;

/**
 * The sending-domain guide: which DNS host serves a domain (read from its NS records), with short steps for that host and a link to its own
 * help page, and the name each record is typed as there. Hosts are matched by their nameservers' suffix; anything else gets the generic guide.
 * The zone is the nearest name, walking up from the domain, that has NS records (example.com for send.example.com). Cached for an hour per domain.
 */
final class DnsHosts
{
    /** @var array<string, array{label: string, ns: list<string>, help_url: ?string, steps: list<string>}> */
    public const HOSTS = [
        'cloudflare' => [
            'label' => 'Cloudflare',
            'ns' => ['.ns.cloudflare.com'],
            'help_url' => 'https://developers.cloudflare.com/dns/manage-dns-records/how-to/create-dns-records/',
            'steps' => ['Sign in to Cloudflare and choose your domain.', 'Open DNS, then Records, and choose Add record.', 'Add each record below: pick its type, paste its name and content, and turn the proxy off (DNS only).', 'Save each record.'],
        ],
        'godaddy' => [
            'label' => 'GoDaddy',
            'ns' => ['.domaincontrol.com'],
            'help_url' => 'https://www.godaddy.com/help/manage-dns-records-680',
            'steps' => ['Sign in to GoDaddy and open your Domain Portfolio.', 'Choose your domain, then DNS.', 'Choose Add New Record for each record below: pick its type, paste its name and value.', 'Save each record.'],
        ],
        'wix' => [
            'label' => 'Wix',
            'ns' => ['.wixdns.net'],
            'help_url' => 'https://support.wix.com/en/article/managing-dns-records-in-your-wix-account',
            'steps' => ['Sign in to Wix and open Domains.', 'Next to your domain, open the menu and choose Manage DNS Records.', 'Under each record type, choose Add Record, then paste its host name and value.', 'Save.'],
        ],
        'squarespace' => [
            'label' => 'Squarespace Domains (formerly Google Domains)',
            'ns' => ['.squarespacedns.com', '.googledomains.com'],
            'help_url' => 'https://support.squarespace.com/hc/en-us/articles/360002101888',
            'steps' => ['Sign in to Squarespace and open Domains.', 'Choose your domain, then DNS, then DNS Settings.', 'Under Custom records, choose Add record for each record below: pick its type, paste its host and data.', 'Save each record.'],
        ],
        'namecheap' => [
            'label' => 'Namecheap',
            'ns' => ['.registrar-servers.com'],
            'help_url' => 'https://www.namecheap.com/support/knowledgebase/article.aspx/434/2237/how-do-i-set-up-host-records-for-a-domain/',
            'steps' => ['Sign in to Namecheap and open Domain List.', 'Choose Manage next to your domain, then Advanced DNS.', 'Choose Add New Record for each record below: pick its type, paste its host and value.', 'Save each record with the tick.'],
        ],
    ];

    public const GENERIC = [
        'label' => 'your DNS host',
        'help_url' => null,
        'steps' => ['Sign in where your domain\'s DNS is managed: often where you bought the domain, or your website builder.', 'Find its DNS settings (DNS records, DNS zone or Advanced DNS).', 'Add each record below with its type, name and value.', 'Save, then come back and choose Check again.'],
    ];

    public function __construct(private DnsLookup $dns) {}

    /** @return array{zone: string, host: array{key: string, label: string, help_url: ?string, steps: list<string>}} */
    public function detect(string $domain): array
    {
        $domain = strtolower(rtrim($domain, '.'));

        return Cache::remember('kit.mail.dns-host.'.$domain, 3600, function () use ($domain): array {
            $labels = explode('.', $domain);
            // Walk up from the domain itself, never to the bare TLD.
            for ($i = 0; $i < count($labels) - 1; $i++) {
                $zone = implode('.', array_slice($labels, $i));
                $nameservers = $this->dns->nameservers($zone);
                if ($nameservers !== []) {
                    return ['zone' => $zone, 'host' => self::host($nameservers)];
                }
            }

            return ['zone' => $domain, 'host' => ['key' => 'generic', ...self::GENERIC]];
        });
    }

    /**
     * @param  list<string>  $nameservers
     * @return array{key: string, label: string, help_url: ?string, steps: list<string>}
     */
    public static function host(array $nameservers): array
    {
        foreach (self::HOSTS as $key => $host) {
            foreach ($nameservers as $ns) {
                foreach ($host['ns'] as $suffix) {
                    if (str_ends_with('.'.strtolower(rtrim($ns, '.')), $suffix)) {
                        return ['key' => $key, 'label' => $host['label'], 'help_url' => $host['help_url'], 'steps' => $host['steps']];
                    }
                }
            }
        }

        return ['key' => 'generic', ...self::GENERIC];
    }

    /**
     * The guide for a domain the provider holds: its host, then one row per record as typed there, with the provider's status for each, and a
     * recommended DMARC TXT (optional: mail verifies without it; its status is read from DNS, cached ten minutes).
     *
     * @param  list<array{type: string, name: string, value: string, priority: ?int, status: string}>  $records
     * @return array{zone: string, host: array{key: string, label: string, help_url: ?string, steps: list<string>}, records: list<array{type: string, host: string, value: string, priority: ?int, ttl: ?string, status: string, optional: bool}>}
     */
    public function guide(string $domain, array $records): array
    {
        ['zone' => $zone, 'host' => $host] = $this->detect($domain);
        $rows = array_map(fn (array $r): array => [
            'type' => strtoupper($r['type']),
            'host' => self::hostField($r['name'], $zone),
            'value' => $r['value'],
            'priority' => $r['priority'],
            'ttl' => null,
            'status' => $r['status'],
            'optional' => false,
        ], $records);
        $dmarc = Cache::remember('kit.mail.dmarc.'.$zone, 600, fn (): bool => array_filter($this->dns->txt('_dmarc.'.$zone), fn (string $v): bool => str_starts_with(strtolower(trim($v)), 'v=dmarc1')) !== []);
        $rows[] = ['type' => 'TXT', 'host' => '_dmarc', 'value' => 'v=DMARC1; p=none;', 'priority' => null, 'ttl' => 'Auto', 'status' => $dmarc ? 'verified' : 'pending', 'optional' => true];

        return ['zone' => $zone, 'host' => $host, 'records' => array_values($rows)];
    }

    /** A record's name as typed at the host: relative to the zone, `@` for the zone itself. Names already relative are kept. */
    public static function hostField(string $name, string $zone): string
    {
        $name = strtolower(rtrim($name, '.'));
        if ($name === $zone || $name === '@' || $name === '') {
            return '@';
        }

        return str_ends_with($name, '.'.$zone) ? substr($name, 0, -strlen('.'.$zone)) : $name;
    }
}
