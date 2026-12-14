<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\SessionUi\ViewModels\ErrorViewModel;

/**
 * The kit's error page (`Workspace/Error/Page`), registered by session-ui as core's default renderer (Registry::defaultErrorPages()), with or without
 * workspace-ui; a host's own Registry::errorPages() wins. Its response is never indexed.
 *
 * The way back is `kit.errors.home_url` when set. Otherwise, with workspace-ui, "your workspaces" (`/me/workspaces`); without it, the app's own home
 * (`fortify.home`, which is `kit.home` unless the app's config/fortify.php says otherwise), where sign-in lands.
 */
final class ErrorPages
{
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
        // An expired page (a form left open past its session's CSRF token) is fixed by reloading the page it was sent from: the session's previous page,
        // never the Referer, so the link can't point off the site.
        [$message, $url, $action] = $status === 419
            ? [$message ?? 'This page was open too long, so it expired. Reload it and try again.', ($request->hasSession() ? $request->session()->previousUrl() : null) ?? '/', 'Reload the page']
            : [$message ?? 'This request is unavailable. Your access or the resource may have changed.', ...self::home()];
        $response = Inertia::render('Workspace/Error/Page', new ErrorViewModel($label, $status, $message, $url, $action))->toResponse($request)->setStatusCode($status);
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
