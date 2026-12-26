<?php

namespace Tey\Kit\Features\Settings\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;

/** One \"Stop these emails\" stop an address holds (Settings › Platform mail), with the operator's \"Send them again\". */
#[TypeScript]
final class MailStopView extends Data
{
    public function __construct(
        /** The From address the reader stopped. */
        public string $sender,
        /** The workspace the stopped mail was sent for; null for the platform's own mail. */
        public ?string $workspace,
        /** When the reader stopped it, as stored; null when unknown. */
        public ?string $stopped_at,
        /** Send them again: removes the stop, after a confirm. */
        public Action $send_again,
    ) {}
}
