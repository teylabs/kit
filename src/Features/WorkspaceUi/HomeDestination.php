<?php

namespace Tey\Kit\Features\WorkspaceUi;

use Illuminate\Http\Request;
use InvalidArgumentException;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;
use Throwable;
use UnexpectedValueException;

/**
 * Where a signed-in person's home is, decided once: the rule the kit's home ("/"), the workspace list (`/me/workspaces`) and sign-in all follow, so
 * none of them sends the person through another to get there. In order:
 *
 * 1. One workspace (the short form): that workspace's dashboard in the full form, `/@{workspace}` (the home itself only redirects).
 * 2. The workspace they last used (the session's `kit.workspace`), while they are an active member and may open its dashboard (account, verified email,
 *    admission, `dashboard.read`; the dashboard turned off still opens its root, which opens another page).
 * 3. The one workspace they can reach from the list (the switcher's landings, each decided in its own workspace): that landing.
 * 4. Otherwise null: the workspace list. So are no workspaces, several without a pick, a guest, and any failure: it fails closed, never to a workspace.
 */
final class HomeDestination
{
    /**
     * Where a signed-in person lands from the kit's home and from sign-in: the app's `kit.landing` when it sets one (a class the container builds and
     * invokes, or a callable, given the user and the request, returning a URL), else this rule, else the workspace list (`/me/workspaces`).
     */
    public static function landing(Request $request): string
    {
        $landing = config('kit.landing');
        if ($landing === null) {
            return self::resolve($request) ?? WorkspaceUrl::chooser();
        }
        if (is_string($landing) && class_exists($landing)) {
            $landing = app($landing);
        }
        if (! is_callable($landing)) {
            throw new InvalidArgumentException('kit.landing must be null, an invokable class or a callable, '.get_debug_type($landing).' given.');
        }
        $url = $landing($request->user('web'), $request);
        if (! is_string($url) || $url === '') {
            throw new UnexpectedValueException('kit.landing must return a URL, '.get_debug_type($url).' returned.');
        }

        return $url;
    }

    public static function resolve(Request $request): ?string
    {
        if ($request->user('web') === null) {
            return null;
        }
        try {
            // Sign-in may have read the short form before anyone was signed in: decided again for the person now signed in.
            $request->attributes->remove('kit.short_urls');
            $workspace = WorkspaceUrl::currentMemberId($request);
            if ($workspace !== null && WorkspaceUrl::short($request)) {
                return WorkspaceUrl::full($workspace);
            }
            if ($workspace !== null && self::opens($request->user('web'), $workspace)) {
                return WorkspaceUrl::to($workspace, '', null, $request);
            }

            return self::reachable($request);
        } catch (Throwable) {
            return null;
        }
    }

    /** The list's own pick (workspace-ui's workspace opener, which the list also follows): its one reachable workspace, or null. */
    public static function reachable(Request $request): ?string
    {
        return app(Registry::class)->opensWorkspace($request);
    }

    /** Whether the person may open the workspace's dashboard: the same check DashboardController makes. Any refusal is a no, except the dashboard turned off: then its root opens another page. */
    private static function opens(object $user, int $workspace): bool
    {
        try {
            return Workspaces::run($workspace, function () use ($user): bool {
                return (bool) app(Access::class)->authorize(new Principal((int) $user->getKey()), 'dashboard.read');
            });
        } catch (\RuntimeException $refused) {
            return $refused->getMessage() === 'capability_unavailable';
        }
    }
}
