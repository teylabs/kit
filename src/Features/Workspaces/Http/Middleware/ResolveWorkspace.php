<?php

namespace Tey\Kit\Features\Workspaces\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use ReflectionException;
use ReflectionProperty;
use RuntimeException;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Core\StalePage;
use Tey\Kit\Features\Core\Toast;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * Turns the route's `{workspace}` slug into the workspace id the controllers take. A route without the slug is the
 * short form: it means the session's current workspace, else the user's only one, else the workspace list. Someone
 * who is not an active member gets `workspace_not_found` (a 404) before anything runs in the workspace. Otherwise the
 * rest of the request runs inside `Workspaces::run()`: the workspace is the current tenant (the switch tasks set
 * Concierge's context, the permission team and flush Pennant), the response and its Inertia props are built inside it,
 * and the tenant that was current before comes back afterwards, even on failure. Terminating callbacks the request
 * registers run inside the workspace too, and the tenant is restored after them even when one throws. What each person
 * may do in the workspace is still decided by each operation: an active member without the permission gets a 403.
 *
 * A write (not a GET) whose page was drawn for another workspace (the `X-Kit-Page-Workspace` header, StalePage) is refused 409 `workspace_changed` once the
 * member is known, before the session's workspace moves; a request without the header is not checked.
 *
 * A workspace being deleted (closed, `deleting_at`) opens no page: its members are sent to the workspace list with a notice that the deletion is in
 * progress (a JSON request is refused `workspace_deleting`); anyone else finds it absent, as before.
 */
class ResolveWorkspace
{
    private static bool $warned = false;

    public function handle(Request $request, Closure $next): mixed
    {
        $route = $request->route();
        $slug = $route->parameter('workspace');
        if ($slug === null) {
            $workspace = $this->current($request);
            if ($workspace === null) {
                // A write from a page drawn for a workspace the session no longer resolves to (left, or a second one joined with none remembered) is that
                // page's refusal, not a redirect to the chooser that would swap the page and lose its form.
                if (StalePage::drawn($request, StalePage::WORKSPACE_HEADER) !== null) {
                    return StalePage::refuse(StalePage::WORKSPACE_CHANGED, $request);
                }

                return redirect(WorkspaceUrl::chooser());
            }
        } else {
            $workspace = Workspaces::query()->where('slug', $slug)->first() ?? throw new RuntimeException('workspace_not_found');
        }
        if ($workspace->isDeleting()) {
            $user = $request->user('web');
            if (! $user instanceof Member || ! RequestMemo::membership($user, $workspace)?->isActive()) {
                throw new RuntimeException('workspace_not_found');
            }
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                throw new RuntimeException('workspace_deleting');
            }
            $request->session()->forget('kit.workspace');
            Toast::info((string) $workspace->name.' is being deleted.', 'Deletion is in progress. Its pages are closed.');

            return redirect(WorkspaceUrl::chooser());
        }
        // Controllers take their route parameters in order, workspace first, which a short path's parameters lack.
        $parameters = $route->parameters();
        unset($parameters['workspace']);
        $route->parameters = ['workspace' => (string) $workspace->getKey()] + $parameters;
        $user = $request->user('web');
        if ($user === null || ! RequestMemo::membership($user, $workspace)?->isActive()) {
            throw new RuntimeException('workspace_not_found');
        }
        // A write from a page drawn for another workspace (StalePage): a short-form page whose session has since opened another workspace in another tab.
        // Refused before the session moves or anything runs in this workspace, and only after the membership check, so the answer never says a slug exists.
        $drawn = StalePage::drawn($request, StalePage::WORKSPACE_HEADER);
        if ($drawn !== null && $drawn !== (string) $workspace->getKey()) {
            return StalePage::refuse(StalePage::WORKSPACE_CHANGED, $request);
        }
        // The workspace this page is drawn for: session-ui's `kitSession` share names it, and the page's writes send it back.
        $request->attributes->set('kit.page_workspace', (int) $workspace->getKey());
        $request->session()->put('kit.workspace', $workspace->getKey());
        // The page and its layout look the workspace up by id (settings pages, their navigation): this row answers them.
        Workspaces::remember($workspace);
        $app = app();
        $callbacks = $this->terminatingCallbacks($app);
        $start = $callbacks === null ? 0 : count($callbacks->getValue($app));
        try {
            return Workspaces::run($workspace, function () use ($request, $next): mixed {
                return $next($request);
            });
        } finally {
            // Terminating callbacks run after the response is sent, once the tenant is restored. The ones this request registered are
            // taken out and run together inside the workspace, and what was current then comes back even when one of them throws.
            $registered = $callbacks === null ? [] : array_slice($callbacks->getValue($app), $start);
            if ($registered !== []) {
                $callbacks->setValue($app, array_slice($callbacks->getValue($app), 0, $start));
                $app->terminating(function () use ($app, $workspace, $registered): void {
                    Workspaces::run($workspace, function () use ($app, $registered): void {
                        foreach ($registered as $callback) {
                            $app->call($callback);
                        }
                    });
                });
            }
        }
    }

    /**
     * Laravel's list of terminating callbacks, which it keeps in a protected property with no accessor. If an upgrade renames it or changes its
     * type, the request is still served: the callbacks are left to Laravel, so they run outside the workspace, and a warning says so once.
     */
    private function terminatingCallbacks(object $app): ?ReflectionProperty
    {
        try {
            $property = new ReflectionProperty($app, $this->callbacksProperty());
            if (is_array($property->getValue($app))) {
                return $property;
            }
        } catch (ReflectionException) {
        }
        if (! self::$warned) {
            self::$warned = true;
            Log::warning('ResolveWorkspace cannot reach Laravel\'s protected Application::$'.$this->callbacksProperty().' (missing or not an array): terminating callbacks a workspace request registers run outside the workspace.');
        }

        return null;
    }

    /** @internal The property's name; a check overrides it to simulate an upgrade that renamed it. */
    protected function callbacksProperty(): string
    {
        return 'terminatingCallbacks';
    }

    private function current(Request $request): ?Workspace
    {
        $user = $request->user('web');
        $remembered = $request->session()->get('kit.workspace');
        if ($remembered !== null && ($workspace = Workspaces::find($remembered)) !== null && ! $workspace->isDeleting() && RequestMemo::membership($user, $workspace)?->isActive()) {
            return $workspace;
        }
        $memberships = WorkspaceUrl::memberships($user);

        return count($memberships) === 1 ? $memberships[0] : null;
    }
}
