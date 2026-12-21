<?php

namespace Tey\Kit\Features\Core;

use Illuminate\Http\Request;

/**
 * Marks a request whose response is the error page. An error page draws no breadcrumb trail and no breakout strip: the route it failed on may never have
 * bound its models (a 404 for another workspace's record leaves `{invoice}` a string), so a typed crumb closure would throw and turn the 404 into a 500.
 * Core's renderer marks the request before it calls the adopted error page (Registry::errorPages()), and so does ErrorViewModel, for a host that renders
 * it itself. Any 403 or 404 an exception answers is marked before any renderer runs (CoreProvider), so a host's own error page, rendered from its own
 * render() or respond() without either, has no trail either.
 */
final class ErrorPage
{
    private const ATTRIBUTE = 'kit.error_page';

    public static function mark(Request $request): void
    {
        $request->attributes->set(self::ATTRIBUTE, true);
    }

    public static function is(Request $request): bool
    {
        return $request->attributes->get(self::ATTRIBUTE) === true;
    }
}
