<?php

namespace Tey\Kit\Features\SessionUi\Fortify;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Responses\PasswordResetResponse as FortifyPasswordReset;

/**
 * The answer to a successful password reset: Fortify's own (200 `{"message"}` for JSON, else a redirect to its `password-reset` redirect, sign in by
 * default, with the `status` flash), plus the reset address as old input, so the sign-in page opens with it filled in. Flashed to the session, never in the URL.
 */
final class SignInAfterReset implements PasswordResetResponse
{
    public function __construct(private FortifyPasswordReset $fortify) {}

    /** Only Fortify's default response is wrapped; a host's own binding is kept. */
    public static function replaces(object $response): bool
    {
        return $response::class === FortifyPasswordReset::class;
    }

    public function toResponse($request)
    {
        $response = $this->fortify->toResponse($request);
        $email = $request->input(Fortify::email());

        return $response instanceof RedirectResponse && is_string($email) ? $response->withInput(['email' => $email]) : $response;
    }
}
