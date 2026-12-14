<?php

namespace Tey\Kit\Features\EarlyAccess;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * EarlyAccessForm::props() as a typed value (earlyAccess.ts `EarlyAccessFormView`), for a ViewModel prop: `public function earlyAccess(): EarlyAccessFormView`
 * returning EarlyAccessForm::view(), so the page's generated ViewModel names the type the component takes.
 */
#[TypeScript]
final class EarlyAccessFormView extends Data
{
    /**
     * @param  list<EarlyAccessFieldData>  $fields
     * @param  array{label: string, description: string|null}  $updates
     * @param  array{heading: string, body: string}  $thanks
     */
    public function __construct(
        public string $action,
        public array $fields,
        public string $siteKey,
        public string $turnstileAction,
        public array $updates,
        public string $submit,
        public array $thanks,
        public bool $sent,
    ) {}
}
