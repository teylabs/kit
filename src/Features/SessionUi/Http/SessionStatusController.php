<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tey\Kit\Features\Core\Routing\PublicRoute;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * GET /session?as=<id>&in=<workspace id> (`kit.routes.session-ui.check_path`; the deprecated /kit/session answers the same for one release): whether this browser is still signed in as the person with that id, in that workspace, as
 * `{ signed_in, workspace_matches, guest }`, booleans only. A kit form whose save came back 419 asks with the ids its page was rendered for (the `pageSession`
 * share, which also names the path; `in` is left out on a personal page, where no workspace is checked) before it retries (formFrame.ts's useSaveFailure). `signed_in` is true only
 * when the session's user has that id and, given `in`, the session's workspace (as a short-form page would resolve it: the remembered one, else the
 * person's only one) is that workspace: then the save is retried once. A remember-me cookie that restarted the session leaves no remembered workspace, so
 * a page drawn for one of several workspaces is not retried into whichever the session would fall back to. `workspace_matches` is false only when that
 * person is signed in but in another workspace (or none), and the form says so instead of asking them to sign in; it is true otherwise, so it never says
 * anything about someone else's session (`guest` says only whether anyone is signed in, never who). Signed out, signed in as someone else, or no `as`, answers `signed_in` false, and the form says the session
 * ended and links to sign in. `guest` is true while no one is signed in: a page drawn for a guest (a public form, `pageSession.user` null) asks with no
 * `as`, and retries its 419 once only while the browser is still a guest, so a sign-in in another tab before the check stops the retry. It never says who is
 * signed in or where. Reading the user signs a remember-me cookie back in, and the `web` group's
 * response carries a fresh XSRF-TOKEN cookie, which the retry sends. Never cached.
 */
#[PublicRoute('Whether this browser is still signed in, asked by a kit form whose save came back 419; a signed-out answer is the point')]
final class SessionStatusController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $as = $request->query('as');
        $person = Users::is($user) && is_string($as) && $as !== '' && hash_equals((string) $user->getAuthIdentifier(), $as);
        $in = $request->query('in');
        // No `in` (a personal page): no workspace to check. Given one, it must be the session's own; a host without workspaces has none, so never matches.
        $here = ! is_string($in) || $in === '' || ($person && app(Registry::class)->adopts('workspaces') && (string) WorkspaceUrl::currentMemberId($request) === $in);

        return response()->json(['signed_in' => $person && $here, 'workspace_matches' => ! $person || $here, 'guest' => $user === null])->header('Cache-Control', 'no-store, private');
    }
}
