<?php

use Illuminate\Http\Request;
use Tey\Kit\Features\SessionUi\PageShell;

/** A host's login response written before 0.23: it sends the viewer to the one workspace whose choice has a url. Choices carry no url since 0.23. */
function kitPhpstanReachableWorkspace(PageShell $shell, Request $request): ?string
{
    $urls = [];
    foreach ($shell->choices($request) as $choice) {
        if ($choice['url'] !== null) {
            $urls[] = $choice['url'];
        }
    }

    return count($urls) === 1 ? $urls[0] : null;
}
