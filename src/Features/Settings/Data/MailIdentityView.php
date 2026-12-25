<?php

namespace Tey\Kit\Features\Settings\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A workspace's mail identity, its custom domain's status, the address mail actually goes from right now, and its sign-off and mailing address. */
#[TypeScript]
final class MailIdentityView extends Data
{
    /**
     * @param  list<array{type: string, name: string, value: string, priority: ?int, status: string}>  $dns_records
     */
    public function __construct(
        public int $workspace_id,
        public ?string $sender_name,
        public string $sender_name_default,
        #[LiteralTypeScriptType("'platform' | 'domain'")]
        public string $from_mode,
        public ?string $domain,
        public string $from_local,
        #[LiteralTypeScriptType("'none' | 'pending' | 'verified' | 'failed'")]
        public string $domain_status,
        public array $dns_records,
        public ?string $checked_at,
        #[LiteralTypeScriptType("'member' | 'fixed' | 'custom'")]
        public string $reply_to_mode,
        public ?string $reply_to_address,
        public string $platform_address,
        public ?string $fixed_reply_to,
        public string $effective_from,
        public int $version,
        /** The setup guide for the custom domain (DnsHosts::guide): its DNS host with steps, and each record as typed there with its status. */
        #[LiteralTypeScriptType("{ zone: string; host: { key: string; label: string; help_url: string | null; steps: string[] }; records: { type: string; host: string; value: string; priority: number | null; ttl: string | null; status: 'pending' | 'verified' | 'failed'; optional: boolean }[] } | null")]
        public ?array $guide = null,
        /** Closes each mail; null for none. */
        public ?string $sign_off = null,
        /** Given with the workspace's name at each mail's foot; null leaves the line out. */
        public ?string $mailing_address = null,
        /** How often the background re-check runs (`kit.mail_identity.recheck`); null while it is off, so only Check now reads the domain again. */
        #[LiteralTypeScriptType("'hourly' | 'daily' | null")]
        public ?string $recheck = null,
    ) {}
}
