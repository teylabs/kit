<?php

namespace Tey\Kit\Features\Settings\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The platform's mail footer as its operators set it (Settings › Platform mail), and what each empty field falls back to. */
#[TypeScript]
final class PlatformMailView extends Data
{
    public function __construct(
        /** The saved mailing address; null keeps `kit.brand.postal_address`. */
        public ?string $mailing_address,
        /** The saved credit line; null keeps `kit.brand.mail_credit`, else `{name}, by {legal name}`. */
        public ?string $credit_text,
        /** The credit an empty credit line keeps, as it prints; empty when there is none. */
        public string $default_credit,
        /** The address an empty mailing address keeps; empty when there is none. */
        public string $default_mailing_address,
        /** The support contact the footer leads with; empty when there is none. */
        public string $contact,
        /** The legal name a saved credit line must contain; empty when it need not (private mode, or none set). */
        public string $legal_name,
    ) {}

    /** @param  array{mailing_address: ?string, credit_text: ?string}  $saved
     *  @param  array{credit: string, mailing_address: string, contact: string, legal_name: string}  $defaults */
    public static function of(array $saved, array $defaults): self
    {
        return new self($saved['mailing_address'], $saved['credit_text'], $defaults['credit'], $defaults['mailing_address'], $defaults['contact'], $defaults['legal_name']);
    }
}
