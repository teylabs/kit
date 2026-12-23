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
        /** The saved credit line; null keeps `{verb} by {legal name}`. */
        public ?string $credit_text,
        /** Where the saved credit line links; null for no link. */
        public ?string $credit_url,
        /** The footer's first line, as every platform mail prints it. */
        public string $default_identity,
        /** The credit an empty credit line keeps, as it prints; empty when there is none. */
        public string $default_credit,
        /** The address an empty mailing address keeps; empty when there is none. */
        public string $default_mailing_address,
        /** The support address the footer ends with; empty when there is none. */
        public string $contact,
    ) {}

    /** @param  array{mailing_address: ?string, credit_text: ?string, credit_url: ?string}  $saved
     *  @param  array{identity: string, credit: string, mailing_address: string, contact: string}  $defaults */
    public static function of(array $saved, array $defaults): self
    {
        return new self($saved['mailing_address'], $saved['credit_text'], $saved['credit_url'], $defaults['identity'], $defaults['credit'], $defaults['mailing_address'], $defaults['contact']);
    }
}
