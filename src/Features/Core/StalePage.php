<?php

namespace Tey\Kit\Features\Core;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A write from a page drawn for another person or workspace than the session now has: the same browser signed in as someone else, or opened another
 * workspace, in another tab. The kit's client sends the page's own ids on every write that isn't a GET (formFrame.ts's sendPageIdentity: Inertia visits
 * and useHttp), from session-ui's `pageSession` share, and the server refuses a mismatch with a 409 before anything is written: session-ui's MatchPageUser for
 * the person, ResolveWorkspace for the workspace. A request without the header (a JSON or API caller, an app's own fetch, a page from before the header)
 * is not checked: that is the deliberate fail-open, so nothing outside the kit's client breaks.
 *
 * The headers guard only against a stale tab of the person's own browser, never against a forged request: the client sets them, so anyone who can send
 * a request can send any ids, or none. Who may do what is still decided by the session, CSRF and each operation's own checks.
 */
final class StalePage
{
    public const USER_HEADER = 'X-Page-User';

    public const WORKSPACE_HEADER = 'X-Page-Workspace';

    /**
     * Deprecated: the names the kit's client sent before 0.187, still read for this release so a tab opened before an upgrade keeps its check, and removed
     * in the next. drawn() prefers the new name when a request sends both.
     */
    public const LEGACY_HEADERS = [self::USER_HEADER => 'X-Kit-Page-User', self::WORKSPACE_HEADER => 'X-Kit-Page-Workspace'];

    public const SESSION_CHANGED = 'session_changed';

    public const WORKSPACE_CHANGED = 'workspace_changed';

    private const MESSAGES = [
        self::SESSION_CHANGED => 'This browser is now signed in as someone else, so nothing was saved. Reload the page.',
        self::WORKSPACE_CHANGED => 'Another workspace was opened in this browser after this page, so nothing was saved. Reload the page, check the workspace, then save again.',
    ];

    /** The id a write's page was drawn for, from `$header` (else its legacy name); null when the request doesn't say (not checked) or is a read. */
    public static function drawn(Request $request, string $header): ?string
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return null;
        }
        foreach ([$header, self::LEGACY_HEADERS[$header] ?? null] as $name) {
            $id = $name === null ? null : $request->header($name);
            if (is_string($id) && $id !== '') {
                return $id;
            }
        }

        return null;
    }

    /**
     * The 409: `{ message, code }` for a JSON caller, else the app's error page at 409 (the kit's carries `code` in its props), else the message as text.
     * Never the back-with-errors a registered 409 conflict gets: the page was drawn for someone or somewhere else, so its form has nothing to correct.
     * `$message` replaces the code's own line where it doesn't fit (a refused Sign out saved nothing).
     */
    public static function refuse(string $code, Request $request, ?string $message = null): Response
    {
        $message ??= self::MESSAGES[$code];
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'code' => $code], 409);
        }
        $page = app(Registry::class)->errorPage();
        if ($page === null) {
            return response($message, 409);
        }
        ErrorPage::mark($request);
        try {
            $response = $page($code, 409, $message, $request);
            $response = $response instanceof Responsable ? $response->toResponse($request) : $response;

            return $response->setStatusCode(409);
        } catch (Throwable $thrown) {
            report($thrown);

            return response($message, 409);
        }
    }
}
