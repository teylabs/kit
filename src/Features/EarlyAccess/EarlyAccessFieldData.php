<?php

namespace Tey\Kit\Features\EarlyAccess;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One field of the early-access form (earlyAccess.ts `EarlyAccessField`): the two built in (name, email), then the app's own (`kit.early_access.fields`). */
#[TypeScript]
final class EarlyAccessFieldData extends Data
{
    /** @param  list<array{value: string, label: string}>  $options */
    public function __construct(
        public string $key,
        public string $label,
        #[LiteralTypeScriptType("'text' | 'email' | 'textarea' | 'select' | 'phone'")]
        public string $type,
        public bool $required,
        public array $options,
        public int $max,
        public ?string $placeholder,
        public ?string $autocomplete,
    ) {}
}
