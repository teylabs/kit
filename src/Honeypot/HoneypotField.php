<?php

namespace Tey\Kit\Honeypot;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What a page passes the kit's `<Honeypot>` (Honeypot::field()): the trap's field name, the start time's field name, and the start time, encrypted. */
#[TypeScript]
final class HoneypotField extends Data
{
    public function __construct(public string $name, public string $startedName, public string $started) {}
}
