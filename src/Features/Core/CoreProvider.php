<?php

namespace Tey\Kit\Features\Core;

use ErrorException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Exceptions\Handler as FrameworkHandler;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\Store;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Spatie\QueryBuilder\Exceptions\InvalidFilterQuery;
use Spatie\QueryBuilder\Exceptions\InvalidQuery;
use Spatie\QueryBuilder\Exceptions\InvalidSortQuery;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tey\Kit\Features\Core\Http\McpRoute;
use Tey\Kit\Features\Core\Http\Middleware\StartKitRequest;
use Throwable;

final class CoreProvider extends ServiceProvider implements Contributes
{
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        // Concierge's refusal of a member who is not active (suspended) is written for the person refused: the 403 page shows it.
        $registry->shownDenials(['not_active']);
        $registry->errors(['workspace_not_found' => 404, 'workspace_mismatch' => 404, 'account_inactive' => 403, 'verification_required' => 403, 'admission_required' => 403, 'workspace_deleting' => 403, 'permission_denied' => 403, 'intent_conflict' => 409, 'unknown_arguments' => 422, 'slug_invalid' => 422, 'slug_taken' => 409]);
    }

    /**
     * PHP refuses a request whose input is too deep or too large ("Input variable nesting level exceeded", `max_input_vars`) with a
     * warning that Laravel raises as an ErrorException. Seen in production as `parse_str(): Input variable nesting level exceeded 64`,
     * thrown from Symfony's `HeaderUtils::parseQuery()` when `Request::fullUrl()` reads a query string like `?a[k0]…[k69]=1`.
     */
    private static function isInputLimit(ErrorException $e): bool
    {
        return str_contains($e->getMessage(), 'Input variable nesting level exceeded') || str_contains($e->getMessage(), 'max_input_vars');
    }

    public function register(): void
    {
        // A request answered with a 403 or a 404 is an error page, whoever renders it: no breadcrumb trail and no breakout strip (ErrorPage), so a
        // person refused a workspace never reads its name there. Marked by the first render callback, which renders nothing: resolving() runs before an
        // app's withExceptions() callbacks (afterResolving), so the mark is set ahead of an app's own render() and respond() too.
        $this->app->resolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof FrameworkHandler) {
                $handler->renderable(function (Throwable $e, Request $request): null {
                    $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : ($e instanceof RuntimeException ? app(Registry::class)->status($e->getMessage()) : null);
                    if ($status === 403 || $status === 404) {
                        ErrorPage::mark($request);
                    }

                    return null;
                });
            }
        });
    }

    public function boot(): void
    {
        // The touched_at pattern (docs/touched-at.md): `$table->touchedAt()` adds the nullable, indexed column, and the set of records touched is
        // forgotten when a request or a job ends, so the next one touches them again.
        Blueprint::macro('touchedAt', function () {
            /** @var Blueprint $this */
            return $this->timestamp('touched_at')->nullable()->index();
        });
        $this->app['events']->listen([RequestHandled::class, JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class], static fn () => Touch::flush());
        // The request's start is core's, so a host without session-ui has it too: StartKitRequest runs first in `web` (first in the group and in the
        // priority list, so no host middleware sorts ahead of it), beginning the request's memos and putting back the kit's Inertia props a flush removed,
        // before the host's middleware, route-model binding or an error page reads them. It joins through the HTTP kernel, which owns the groups, and
        // only once: the kernel skips a class already there, and session-ui no longer adds it.
        // An app without a `web` group (a bare app before its HTTP setup, a console-only install) has nothing to join, and the kernel throws on an unknown group.
        if ($this->app->bound(Kernel::class)) {
            $kernel = $this->app->make(Kernel::class);
            if (method_exists($kernel, 'getMiddlewareGroups') && array_key_exists('web', $kernel->getMiddlewareGroups())) {
                $kernel->prependMiddlewareToGroup('web', StartKitRequest::class);
                $kernel->prependToMiddlewarePriority(StartKitRequest::class);
            }
        }
        // `concierge.active` reads the account through RequestMemo (Http\Middleware\EnsureAccountActive), so later reads reuse it. Set once every
        // provider has booted, after Concierge's own alias.
        $this->app->booted(function (): void {
            // Only where Concierge registered it: a host without Concierge never loads its classes.
            $router = $this->app->make(\Illuminate\Routing\Router::class);
            if (array_key_exists('concierge.active', $router->getMiddleware())) {
                $router->aliasMiddleware('concierge.active', Http\Middleware\EnsureAccountActive::class);
            }
        });
        // Only the framework's own handler takes these: under `artisan`, Collision wraps it in an adapter without them, and HTTP errors are not its job.
        $handler = $this->app->make(ExceptionHandler::class);
        if (! $handler instanceof FrameworkHandler) {
            return;
        }
        // A client's oversized query string is a bad request, not a server fault: answered 400 and never reported.
        $handler->dontReportWhen(fn (Throwable $e): bool => $e instanceof ErrorException && self::isInputLimit($e));
        $handler->renderable(function (ErrorException $e, Request $request) {
            if (! self::isInputLimit($e)) {
                return null;
            }

            return $request->expectsJson() ? response()->json(['error' => 'bad_request'], 400) : response('Bad Request', 400);
        });
        // A save sent after the session ended (an Inertia visit other than GET or HEAD, wanting a page, that finds no one signed in) is answered as an expired page (419),
        // as a CSRF mismatch is: Laravel 13's PreventRequestForgery passes a browser's `Sec-Fetch-Site: same-origin` before it reads the token, so the
        // visit reaches `auth` and would follow its redirect to sign in, swapping the page and losing the form. The 419 lets a kit form keep its input and
        // ask the session check (session-ui's SessionStatusController, formFrame.ts). A full page load, a plain form post and a GET keep the redirect; a request that asks for JSON (even with X-Inertia)
        // keeps its 401. Fortify's Sign out (route `logout`) and session-ui's Switch account (route `account.switch`) keep the redirect too: from a tab whose
        // session already ended there is nothing to keep, both go to sign in anyway, and each is the shell's Inertia POST that would otherwise show "This page
        // expired".
        $handler->renderable(function (AuthenticationException $e, Request $request) use ($handler) {
            if (! $request->header('X-Inertia') || $request->wantsJson() || in_array($request->method(), ['GET', 'HEAD'], true) || $request->routeIs('logout', 'account.switch')) {
                return null;
            }

            return $handler->render($request, new TokenMismatchException('CSRF token mismatch.', 0, $e));
        });
        // A query the table cannot honour (a sort or filter the server does not allow, from a stale link or a hand-edited URL) never reaches the client as a raw 400: an Inertia
        // visit is sent back to the same page without the bad parameter, with a toast; a JSON request gets a 400 it can read; anything else falls through to the error page below.
        if (class_exists(InvalidQuery::class)) {
            $handler->renderable(function (InvalidQuery $e, Request $request) {
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['error' => 'invalid_query', 'message' => $e->getMessage()], 400);
                }
                if ($request->header('X-Inertia') && $request->isMethodSafe()) {
                    $query = $request->query();
                    unset($query[match (true) {
                        $e instanceof InvalidSortQuery => 'sort',
                        $e instanceof InvalidFilterQuery => 'filter',
                        default => 'include',
                    }]);
                    Toast::info('That sort or filter is not available, so it was cleared');

                    return redirect($request->url().($query === [] ? '' : '?'.http_build_query($query)), 303);
                }

                return null;
            });
        }
        // A registered error code below 500 is an expected refusal (a missing record, a denied action), not a fault: answered with its status and never reported.
        // An unregistered message, or a code registered as 5xx, still reports.
        $handler->dontReportWhen(function (Throwable $e): bool {
            if (! $e instanceof RuntimeException) {
                return false;
            }
            $status = app(Registry::class)->status($e->getMessage());

            return $status !== null && $status < 500;
        });
        // A registered error code becomes its status: JSON for API requests, else the adopted error page.
        $handler->renderable(function (RuntimeException $e, Request $request) {
            $registry = app(Registry::class);
            $status = $registry->status($e->getMessage());
            if ($status === null) {
                return null;
            }
            // An MCP route (the kit's or an app's own Mcp::web route, at any path) is JSON whatever it accepts.
            if (($request->expectsJson() && ! $request->header('X-Inertia')) || McpRoute::matches($request)) {
                return response()->json(['error' => $e->getMessage()], $status);
            }
            // A conflict (any registered code answering 409) on an Inertia visit is answered like a validation failure: back, with errors[<code>] in the
            // visit's error bag, so the form keeps the person's edits and reads the conflict from form.errors. No JSON on a visit (pure Inertia).
            if ($status === 409 && $request->header('X-Inertia')) {
                $code = $e->getMessage();

                return back()->withErrors([$code => $registry->message($code) ?? $code], (string) ($request->header('X-Inertia-Error-Bag') ?: 'default'));
            }
            $page = $registry->errorPage();
            if ($page === null) {
                return response($e->getMessage(), $status);
            }
            ErrorPage::mark($request);
            // An error page that can't render (its root view's `@vite` finds no manifest) answers the code's message at its status, never a 500.
            try {
                $response = $page($e->getMessage(), $status, $registry->message($e->getMessage()), $request);

                return $response instanceof Responsable ? $response->toResponse($request) : $response;
            } catch (Throwable $thrown) {
                report($thrown);

                return response($e->getMessage(), $status);
            }
        });
        // Any other HTTP error on a page request (a 400, a 404, a 405, an expired session) is the adopted error page, not the framework's bare default.
        $handler->renderable(function (HttpExceptionInterface $e, Request $request) {
            $registry = app(Registry::class);
            $page = $registry->errorPage();
            if ($page === null || ($request->expectsJson() && ! $request->header('X-Inertia')) || $request->is('api/*', 'mcp/*', 'oauth/*', '.well-known/*') || McpRoute::matches($request)) {
                return null;
            }
            $render = function (Request $request) use ($page, $e) {
                ErrorPage::mark($request);
                $response = $page('http_'.$e->getStatusCode(), $e->getStatusCode(), self::shownDenial($e), $request);

                return method_exists($response, 'toResponse') ? tap($response->toResponse($request), fn ($rendered) => $rendered->setStatusCode($e->getStatusCode())) : $response;
            };
            // A URL that matches no route (a 404, or a 405 for a method it doesn't take) fails in route matching, before the `web` group runs: no session, so a signed-in
            // viewer's page would look signed out ("Sign in"). Its page is rendered through the `web` group instead, so the session and the shell know who is there.
            // A request with no session or remember-me cookie (a scanner's /a/b/c) can't be anyone signed in: it gets the same group with an in-memory session,
            // so it never reads or writes the session store (a serverless database stays asleep) and sets no cookie.
            // An error page that can't render (its root view's `@vite` finds no manifest: no build and no hot file) leaves the error to Laravel's own page at
            // its status, never a 500.
            try {
                if ($request->route() === null && ! $request->hasSession()) {
                    return self::throughWebGroup($request, $render, self::carriesSession($request)) ?? $render($request);
                }

                return $render($request);
            } catch (Throwable $thrown) {
                report($thrown);

                return null;
            }
        });
    }

    /**
     * The refusal's own words for a 403 whose code is listed (Registry::shownDenials(): core's Concierge `not_active`, and a host's own), else null: the page
     * then keeps its generic copy. Only a refusal that is an AuthorizationException carrying its code qualifies; any other 403, and any exception's own message,
     * is never shown. Who is admitted is unchanged: this only words a refusal already made.
     */
    private static function shownDenial(HttpExceptionInterface $e): ?string
    {
        $denied = $e instanceof Throwable ? $e->getPrevious() : null;
        if ($e->getStatusCode() !== 403 || ! $denied instanceof AuthorizationException || ! in_array($denied->getCode(), app(Registry::class)->registeredShownDenials(), true)) {
            return null;
        }
        $message = trim($denied->getMessage());

        return $message === '' ? null : $message;
    }

    /**
     * Runs `$render` through the host's `web` group, minus the middleware that needs a matched route (SubstituteBindings) or a CSRF token (a POST to a URL with no
     * POST route has none; it is still a 405, never a 419). Null when there is no `web` group, or when that group fails: the page then renders as it would
     * have without a session, as a guest, and never errors in turn. Without `$stored` (no session cookie), StartSession (or a host's subclass of it, which still
     * reads the store) is skipped too and the request gets an in-memory session instead: the rest of the group (the host's Inertia shares, the errors bag) runs as for any guest, and the session store is never touched.
     */
    private static function throughWebGroup(Request $request, \Closure $render, bool $stored): mixed
    {
        $router = app('router');
        $group = $router->getMiddlewareGroups()['web'] ?? null;
        if (! is_array($group) || $group === []) {
            return null;
        }
        $skip = ['Illuminate\\Routing\\Middleware\\SubstituteBindings', 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery', 'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken', 'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken'];
        if (! $stored) {
            $skip[] = StartSession::class;
        }
        $middleware = array_values(array_filter($router->resolveMiddleware($group), function (mixed $entry) use ($skip): bool {
            if (! is_string($entry)) {
                return true;
            }
            $class = explode(':', $entry, 2)[0];
            foreach ($skip as $needsRoute) {
                if (is_a($class, $needsRoute, true)) {
                    return false;
                }
            }

            return true;
        }));
        try {
            if (! $stored) {
                $session = new Store((string) config('session.cookie'), new ArraySessionHandler((int) config('session.lifetime', 120)));
                $session->start();
                $request->setLaravelSession($session);
            }

            return (new Pipeline(app()))->send($request)->through($middleware)->then($render);
        } catch (Throwable) {
            return null;
        }
    }

    /** Whether the request carries the session cookie or a remember-me cookie (`remember_{guard}_…`): only then can the page's viewer be someone signed in. */
    private static function carriesSession(Request $request): bool
    {
        return $request->cookies->has((string) config('session.cookie')) || preg_grep('/^remember_/', array_keys($request->cookies->all())) !== [];
    }
}
