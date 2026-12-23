<?php

namespace Tey\Kit\Features\SessionUi\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;

/**
 * Props for pages/Auth/Login/Page.vue.
 *
 * @purpose Returning person: sign in.
 */
#[TypeScript]
final class LoginViewModel extends PageViewModel
{
    /**
     * @param  ?array{url: string, email: string}  $localLogin  an app's one-click local sign-in offer (null where it is not available)
     * @param  ?string  $register  the "Create an account" link, while Fortify's registration feature is on (null where registration is closed)
     * @param  ?array{options_url: string, login_url: string}  $passkey  Fortify's passkey sign-in endpoints, while its passkeys feature is on (else null)
     * @param  ?string  $forgot  the "Forgot your password?" link, while Fortify's resetPasswords feature is on (null where it is off: the route does not exist)
     * @param  ?string  $email  the address to fill in: the one just reset, or the one a failed sign-in was tried with (the old input; null otherwise)
     */
    public function __construct(private string $title, private ?string $status = null, private ?array $localLogin = null, private ?string $register = null, private ?array $passkey = null, private ?string $forgot = null, private ?string $email = null) {}

    public function title(): string
    {
        return $this->title;
    }

    public function status(): ?string
    {
        return $this->status;
    }

    /** @return ?array{url: string, email: string} */
    public function localLogin(): ?array
    {
        return $this->localLogin;
    }

    public function register(): ?string
    {
        return $this->register;
    }

    public function forgot(): ?string
    {
        return $this->forgot;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    /** @return ?array{options_url: string, login_url: string} */
    public function passkey(): ?array
    {
        return $this->passkey;
    }
}
