<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tey\Kit\Features\Core\Routing\PublicRoute;
use Tey\Kit\Features\Core\Users;

/**
 * GET /kit/session?as=<id>: whether this browser is still signed in as the person with that id, as `{ signed_in }`. A kit form whose save came back 419
 * asks with the id its page was rendered for (the `kitSession` share) before it retries (formFrame.ts's useSaveFailure): signed in as them (a rotated token,
 * or a remember-me cookie that restarted the session) retries the save once; signed out, signed in as someone else, or no `as`, answers false, and the form
 * says so and links to sign in. It never says who is signed in. Reading the user signs a remember-me cookie back in, and the `web` group's response carries a fresh XSRF-TOKEN cookie, which
 * the retry sends. Never cached.
 */
#[PublicRoute('Whether this browser is still signed in, asked by a kit form whose save came back 419; a signed-out answer is the point')]
final class SessionStatusController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user('web');
        $as = $request->query('as');
        $signedIn = Users::is($user) && is_string($as) && $as !== '' && hash_equals((string) $user->getAuthIdentifier(), $as);

        return response()->json(['signed_in' => $signedIn])->header('Cache-Control', 'no-store, private');
    }
}
