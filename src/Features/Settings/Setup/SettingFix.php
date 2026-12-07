<?php

namespace Tey\Kit\Features\Settings\Setup;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;

/**
 * A setting blocker or suggestion where it applies (Blockers, Suggestions; docs/settings-blockers.md): the setup row's `detail` and `state`, its `level`,
 * `fix` (the verb, opening the fix modal or the row's link) only for someone with the fix's ability, `link` to the settings, and otherwise `who` may fix it.
 * `dismissible` is true for a suggestion only.
 */
#[TypeScript]
final class SettingFix extends Data
{
    public function __construct(
        public string $key,
        public string $detail,
        #[LiteralTypeScriptType("'ok' | 'info' | 'warning' | 'failing' | 'missing' | 'held' | 'overridden' | 'manual' | 'na'")]
        public string $state,
        #[LiteralTypeScriptType("'blocker' | 'suggestion'")]
        public string $level,
        public bool $dismissible,
        public ?Action $fix,
        public ?Action $link,
        public ?string $who,
        public ?Action $dismiss = null,
    ) {}
}
