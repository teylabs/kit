<?php

namespace Tey\Kit\Features\Workspaces;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Core\Registry;

/** A workspace's first primary navigation page: where landing in a workspace goes when it is not the dashboard. */
final class FirstPage
{
    /**
     * The URL of the first primary navigation link, in navigation order, whose index route exists and, given `$may`, whose ability the viewer holds; null when there is none.
     * A link with a `visible` callback counts only when it returns true for the signed-in viewer in this workspace, asked inside it as the shell asks it, so this
     * agrees with the bar and the switcher; with no viewer, or a workspace they are not a member of, it is skipped (fail closed).
     *
     * @param  ?Closure(string): bool  $may  whether the viewer holds a link's ability; null skips the check
     */
    public static function url(int $workspace, Request $request, ?Closure $may = null): ?string
    {
        foreach (array_filter(app(Registry::class)->navigationLinks(), fn (array $link) => $link['slot'] === 'primary') as $link) {
            $route = config('kit.routes.'.$link['suffix'].'.name', '').'workspaces.'.$link['suffix'].'.index';
            if (Route::has($route) && ($may === null || $may($link['ability'])) && self::visible($link['visible'], $workspace, $request)) {
                return url(WorkspaceUrl::to($workspace, $link['suffix'], $link['suffix'], $request));
            }
        }

        return null;
    }

    /** @param  ?Closure(object, Workspace): bool  $visible */
    private static function visible(?Closure $visible, int $workspace, Request $request): bool
    {
        if ($visible === null) {
            return true;
        }
        $user = $request->user('web');
        $member = $user === null ? null : MemberWorkspaces::workspace($workspace, $user);

        return $member !== null && Workspaces::run($member, function () use ($visible, $user, $member): bool {
            return $visible($user, $member) === true;
        });
    }
}
