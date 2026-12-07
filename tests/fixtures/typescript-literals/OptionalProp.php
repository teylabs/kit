<?php

namespace Tey\Kit\Fixtures\TypeScriptLiterals;

/**
 * An app's own generic class that shares a name with Inertia's: the transformer must not unwrap it.
 *
 * @template T
 */
final class OptionalProp
{
    /** @param T $value */
    public function __construct(public mixed $value) {}
}
