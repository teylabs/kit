<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\ViewModels\ErrorViewModel;
use Throwable;

/**
 * The kit's error page (`Workspace/Error/Page`), registered by session-ui as core's default renderer (Registry::defaultErrorPages()), with or without
 * workspace-ui; a host's own Registry::errorPages() wins. Its response is never indexed.
 *
 * A signed-in viewer's way back is `kit.errors.home_url` when set. Otherwise, with workspace-ui, "your workspaces" (`/me/workspaces`); without it, the app's
 * own home (`fortify.home`, which is `kit.home` unless the app's config/fortify.php says otherwise), where sign-in lands. A guest's is the public home,
 * `kit.errors.guest_home_url` ("/" when unset): the signed-in home would send them to sign in.
 */
final class ErrorPages
{
    /** The page's source, as the app's Vite manifest keys it. */
    public const PAGE = 'resources/js/pages/Workspace/Error/Page.vue';

    /**
     * Whether the app's build has the page. An app that took 0.152 without scaffolding it would answer every error with a page its root view can't load (the
     * Vite manifest refuses it, and the error becomes a 500), so core gets no error page and Laravel answers with the real status. True while Vite runs hot or
     * no manifest is built or found (tests, local work), where the kit can't tell (if the page then can't render, core falls back to Laravel's page at
     * the error's status); false once a manifest exists that doesn't list the page.
     */
    public static function built(): bool
    {
        try {
            $vite = app(Vite::class);
            if ($vite->isRunningHot() || $vite->manifestHash() === null) {
                return true;
            }
        } catch (Throwable) {
            return true;
        }
        try {
            $vite->asset(self::PAGE);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** kit:preflight's probe: the page was never scaffolded (`kit:scaffold session-ui`), or the built assets lack it. */
    public static function missing(): bool
    {
        return ! is_file(base_path(self::PAGE)) || ! self::built();
    }

    public static function render(string $code, int $status, ?string $message, Request $request): Response
    {
        // The error names its page once: the heading and the document title are the same label.
        $label = match ($status) {
            404 => 'Page not found',
            403 => 'Not allowed',
            409 => 'Out of date',
            419 => 'Page expired',
            422 => 'Check your input',
            default => 'Something went wrong',
        };
        PageTitle::name($label, $request);
        // The viewer's way home: a guest's is the public home, never the signed-in one (which sends them to sign in).
        $home = Users::is($request->user('web')) ? self::home() : [self::guestHomeUrl(), 'Go to the home page'];
        // An expired page (a form left open past its session's CSRF token) is fixed by reloading the page it was sent from: the session's previous page,
        // never the Referer, so the link can't point off the site. A 404 says the page isn't there; any other error keeps the refusal's copy.
        [$message, $url, $action] = $status === 419
            ? [$message ?? 'This page was open too long, so it expired. Reload it and try again.', ($request->hasSession() ? $request->session()->previousUrl() : null) ?? '/', 'Reload the page']
            : [$message ?? ($status === 404 ? 'This page doesn’t exist. It may have moved, or the link may be wrong.' : 'This request is unavailable. Your access or the resource may have changed.'), ...$home];
        $response = Inertia::render('Workspace/Error/Page', new ErrorViewModel($label, $status, $message, $url, $action, $home[0], $code))->toResponse($request)->setStatusCode($status);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** `kit.errors.home_url`: null, or a non-empty URL or path. Anything else stops the boot (session-ui checks it when it contributes). */
    public static function homeUrl(): ?string
    {
        $url = config('kit.errors.home_url');
        if ($url !== null && (! is_string($url) || trim($url) === '')) {
            throw new InvalidArgumentException('kit.errors.home_url must be a URL or path, or null for the default; '.get_debug_type($url).' given.');
        }

        return $url;
    }

    /** `kit.errors.guest_home_url`: a guest's way home, "/" when unset; a non-empty URL or path. Anything else stops the boot. */
    public static function guestHomeUrl(): string
    {
        $url = config('kit.errors.guest_home_url') ?? '/';
        if (! is_string($url) || trim($url) === '') {
            throw new InvalidArgumentException('kit.errors.guest_home_url must be a URL or path, or null for "/"; '.get_debug_type($url).' given.');
        }

        return $url;
    }

    /** @return array{string, string} the recovery link and its label */
    private static function home(): array
    {
        $url = self::homeUrl();
        if ($url !== null) {
            return [$url, 'Go to the home page'];
        }

        return app(Registry::class)->adopts('workspace-ui') ? ['/me/workspaces', 'Return to your workspaces'] : [(string) config('fortify.home', '/'), 'Go to the home page'];
    }
}
