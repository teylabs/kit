<?php

namespace Tey\Kit\Features\WorkspaceUi\Http;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\Core\Routing\PublicRoute;
use Tey\Kit\Features\WorkspaceUi\HomeDestination;

/**
 * The kit's home (`kit.home`, "/" by default). A guest gets the app's marketing page (`kit.home_guest`, an invokable the container builds), else sign-in.
 * Anyone signed in gets a temporary, never-cached redirect to where the app lands them (HomeDestination::landing: `kit.landing`, else their single
 * workspace or the one they last used and may still open, else the workspace list). The redirect varies by session, so no cache may keep it or serve the guest's page to them.
 */
#[PublicRoute('The home page: guests see the marketing page, signed-in users are sent on', open: true)]
class HomeController
{
    public function __invoke(Request $request): mixed
    {
        if ($request->user('web') === null) {
            $guest = config('kit.home_guest');
            $response = is_string($guest) && $guest !== '' ? app($guest)($request) : redirect('/login');
            $response = $response instanceof Responsable ? $response->toResponse($request) : $response;
            if ($response instanceof Response) {
                $response->headers->set('Vary', 'Cookie', false);
            }

            return $response;
        }

        return redirect(HomeDestination::landing($request))->withHeaders(['Cache-Control' => 'no-store, private', 'Vary' => 'Cookie']);
    }
}
