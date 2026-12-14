<?php

namespace Tey\Kit\Features\Core\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A colour a comment or note carries (comments.ts `CommentColour`): `tone` picks its accent, `label` names it, `meaning` shows beside the time. */
#[TypeScript]
final class CommentColour extends Data
{
    public function __construct(public string $key, public string $label, public string $tone, public ?string $meaning = null) {}
}
