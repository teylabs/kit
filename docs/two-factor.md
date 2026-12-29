# Two-factor authentication

Security, at `/me/security`, is where a person turns on two-factor authentication, confirms it with a code from their authenticator app and sees their recovery codes. Since 0.137.0 every host with session-ui has it, including an auth-only host (core, shell and session-ui). With `kit.two_factor.required` on, nobody signed in gets past it until they have confirmed an authenticator.

## Security on every host

| Host | Who serves Security | Its trail | Middleware |
| --- | --- | --- | --- |
| With workspace-ui | workspace-ui, one of the account pages under `/me`, as before | Account › Security | `auth:web`, `concierge.active` |
| Auth-only, with workspaces | session-ui | Security (its own root) | `auth:web`, `concierge.active` |
| Auth-only, core and shell alone | session-ui | Security (its own root) | `auth:web` |
| Auth-only with the account home on (`kit.routes.session-ui.account`) | session-ui | Account › Security | as the row above for the host |

Both features load the same routes (`SecurityRoutes`) and the same controllers, so the page, its actions and its route name (`me.security`) are the same everywhere. A host has them once: session-ui loads them only when workspace-ui is not adopted, and a workspace host's routes are exactly as they were in 0.136.0. `kit.routes.session-ui` (prefix, middleware, name, enabled) governs them on either host.

The routes:

- `GET /me/security`: the page. While setup waits for a code, it carries the QR code and setup key (`qr_svg`, `secret_key`) only while turning it on (which takes the password) ran in this session within `auth.password_timeout`, read from the kit's own `kit.two_factor.shown_at`, never Laravel's `auth.password_confirmed_at`; otherwise both are null and the page asks for the password to show a new one. A signed-in session alone never reads the secret.
- `POST`, `PUT` and `DELETE /me/security/two-factor`: turn it on (the password again; a 409 once confirmed, which changes nothing), confirm it (the password again and the app's code), turn it off (the password again).
- `POST /me/security/recovery-codes`: new codes in place of the old ones (the password again). They are shown once.
- `DELETE /me/security/sessions` and `DELETE /me/security/devices/{device}`: sign out every other device, or one ([signed-in-devices.md](signed-in-devices.md)). Neither needs Concierge.
- `PATCH` and `DELETE /me/security/passkeys/{key}`: rename or remove a passkey (a 404 without Fortify's passkeys feature).

**An auth-only host needs the page file.** The page is workspace-ui's stub, `resources/js/pages/Workspace/Account/Security/Page.vue`. Write it into the app once with:

```sh
php artisan kit:scaffold workspace-ui --only=resources/js/pages/Workspace/Account/Security
```

It imports only from `@kit/ui`. Link to `/me/security` from the app's own account menu (`Registry::navigation(..., 'user-menu')`), since an auth-only host has no Account page to list it, or turn on session-ui's account home, which lists it under Account and links Account settings from the account menu ([README](../README.md#auth-only-session-ui-and-workspace-ui)).

The user model needs Fortify's `TwoFactorAuthenticatable` trait, and the `users` table Fortify's two-factor columns (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`). Fortify's `twoFactorAuthentication` feature is on by the kit's defaults.

## Requiring it

```php
// config/kit.php
'two_factor' => ['required' => true],
```

Or `KIT_TWO_FACTOR_REQUIRED=true` with the kit's default. Off by default, and then nothing changes.

On, session-ui's `RequireTwoFactor` middleware (in `web`) holds every signed-in person who has no confirmed authenticator:

- A page visit, Inertia or plain, redirects to Security, which says "Turn on two-factor authentication to continue." A post is sent there with a 303 and does nothing.
- A JSON request gets a 403 with that message.
- An authenticator that is only waiting for its code does not count. The person is let through once it is confirmed.

These still pass, so the person is never stuck in a loop: Security itself, its two-factor and recovery-code actions, signing out (`logout`), switching account, password confirmation (`password.confirm*`), and Fortify's own `two-factor.*` and `verification.*` routes. A guest is not held; signing in is the app's own concern. The kit's other pages, such as the welcome steps, are held like the app's.

It fails closed. A value that is not `true` or `false` stops every request (a `KIT_TWO_FACTOR_REQUIRED` that isn't a boolean reads as null, so it stops them too, never turning the requirement off), and so does turning it on without Fortify's two-factor feature, without the trait on the user model, or with session-ui's routes off (there is no Security page to send anyone to).

## Checks

`composer test:session-security` boots a core, shell and session-ui host and, over HTTP, enrols, confirms and regenerates recovery codes at `/me/security`; then, with the setting on, sees an app page redirect until the code is confirmed and open afterwards, signing out and switching account pass, and nothing changes with it off. `composer test:host-boot` checks that a workspace host's Security routes are as in 0.136.0 and that no method and path is routed twice. Not covered: a browser run of the page, and a real host's own pages.
