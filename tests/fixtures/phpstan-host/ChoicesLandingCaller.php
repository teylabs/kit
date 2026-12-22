<?php

use Illuminate\Http\Request;
use Tey\Kit\Features\SessionUi\PageShell;

/** The same response as the Upgrading notes describe it: each choice's page from landings(), by id. */
function kitPhpstanReachableLanding(PageShell $shell, Request $request): ?string
{
    $landings = $shell->landings($request);
    $urls = [];
    foreach ($shell->choices($request) as $choice) {
        if (($landings[$choice['id']] ?? null) !== null) {
            $urls[] = $landings[$choice['id']];
        }
    }

    return count($urls) === 1 ? $urls[0] : null;
}
