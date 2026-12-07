<?php

namespace Tey\Kit\Features\Settings\Integrations\SessionUi;

use Illuminate\Http\Request;
use Tey\Kit\Features\SessionUi\SafeRedirect;

/** Where a settings section's save goes after an inline fix: the form's `return` field when it is same-origin, else the section's own `$default`. */
final class FixReturn
{
    public static function to(Request $request, string $default): string
    {
        $return = $request->input('return');

        return SafeRedirect::sameOrigin(is_string($return) ? $return : null, $default, $request->getSchemeAndHttpHost());
    }
}
