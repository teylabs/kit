# Onboarding

An invited person goes from the invitation email to the workspace on kit screens, with one email in all:

1. **Invitation email.** Concierge issues the invitation; workspace-ui (session-ui before 0.6.0) sends the kit's branded email (the inviter's name and message) in place of Concierge's plain one.
2. **Invitation page** (`/invitations/{token}`). It explains the invitation and offers the next step: accept, sign in, or create the account.
3. **Create the account.** Name and password, with the password rules shown before typing. The invited address is verified by the invitation itself, so no verification email follows.
4. **Welcome steps**, then the workspace, where an app with passkeys offers "Add a passkey for next time".

## The invited address is verified

The token in an invitation reaches only the invited address, so using it proves that address:

- A new account made from an invitation is created verified.
- A signed-in account that isn't verified yet, whose email is the invited one, sees the invitation ready to accept (not "verify your email"), and is verified when it accepts a member or workspace (tenant) invitation. Concierge does this (0.8.3 and later), inside the accept.
- An account with a different address is never verified by someone else's invitation.

The kit fires no `Registered` event for an invited account, and even if the app's own listener runs, Laravel's `SendEmailVerificationNotification` skips a verified user.

## Password policy

The kit's default follows NIST 800-63B: **at least 8 characters, and not found in a known data breach**, with no composition rules (no required mixed case, numbers or symbols).

- session-ui sets it as `Password::defaults()` (`Tey\Kit\Features\SessionUi\PasswordPolicy`). An app that calls `Password::defaults()` in its own provider replaces it, because the app's providers boot after the kit's.
- Every kit password field validates with `Password::defaults()`: invitation sign-up, change password and password reset.
- The breach check uses Laravel's `uncompromised()` (Have I Been Pwned's range API, k-anonymous). Its failure reads "This password has appeared in a data breach, so it isn't safe. Pick another.", from `kit::validation.password.uncompromised`. Override it in `lang/vendor/kit/{locale}/validation.php`.
- Existing users aren't asked to change their password. The rule applies the next time a password is set.

### The rules under the field

`<PasswordInput rules />` shows the rules under a new-password field before anything is typed (`PasswordRules`): "At least 8 characters", ticked as soon as it is met, and a neutral note, "Checked against known breaches when you submit" (an info icon, not a checklist item; the server checks on submit, with no live third-party fetch). The numbers come from the rule in force (`kitPassword`, shared on every page from `Password::defaults()`), so an app's own minimum shows correctly. The list is joined to the input's `aria-describedby`.

## Password reset

The kit turns on Fortify's `resetPasswords`, with kit pages for both steps:

1. **Forgot your password?** on the sign-in page leads to `Auth/ForgotPassword` (`/forgot-password`). It emails a reset link, and says the same thing whether or not the address has an account: session-ui answers both of Fortify's reset-link responses (`SuccessfulPasswordResetLinkRequestResponse` and `FailedPasswordResetLinkRequestResponse`, which Fortify picks by whether the broker returned `RESET_LINK_SENT`) with `kit::ui.auth.reset_link_sent`, flashed as `status` (or `200 {"message"}` for JSON). A malformed address is still a 422, and throttling a 429. A host that bound its own neutral reset-link response can drop it; one that keeps its binding keeps its own answer, since the kit replaces only Fortify's defaults.
2. The emailed link opens `Auth/ResetPassword` (`/reset-password/{token}`). The person chooses the new password under the same policy, with the rules shown and the same breach message (`Tey\Kit\Features\SessionUi\Fortify\ResetPassword`). It then returns to sign in with a note.

The host's mail must be able to send Laravel's password-reset notification, and `auth.passwords` needs its `password_reset_tokens` table (Laravel's default migration). A completed reset through the emailed link also verifies the account's email (Concierge). This is how the first owner from `concierge:owners` sets a password and lands verified.

## Password confirmation

`Auth/ConfirmPassword` is Fortify's `password.confirm` page (`/user/confirm-password`): a route behind the `password.confirm` middleware sends the person here, and after the password they return to it. Fortify registers these routes with no feature flag, so there is nothing to turn on.

Both ways out stay on the app, through `Tey\Kit\Features\SessionUi\SafeRedirect::sameOrigin()`:

- **Cancel** is resolved by the bound `Tey\Kit\Features\SessionUi\Contracts\ConfirmPasswordCancelUrl` (the kit's `ConfirmPasswordCancel`). Its order: a `cancel` query parameter, then the referer, each only when it is a plain path or an http(s) URL on `app.url`'s scheme, host and port without credentials (never `//host`, `/\host`, `javascript:` and the like); then the intended URL one level up when a real GET route that is not a guest page answers there; then `kit.home`. A refused step falls through to the next. Bind your own `ConfirmPasswordCancelUrl` to decide it yourself, and keep its URL on the app (`SafeRedirect::sameOrigin`).
- **After confirming**, the intended URL is followed under the same rule (`Fortify\PasswordConfirmed`, bound as Fortify's `PasswordConfirmedResponse`); an off-site one lands on `kit.home`.

The rule refuses other hosts, `//host`, `/\host` and any backslash, schemes other than http(s) (`javascript:`, `data:`), credentials in the URL, whitespace and control characters.

## Passkey offer

After an invited sign-up, an app with passkeys shows "Add a passkey for next time" at the top of the first shell page (`PasskeyOffer`, in the shell layout).

- **Add a passkey** runs Fortify's own registration: the options from `/user/passkeys/options`, the browser's `navigator.credentials.create()`, then the credential to `/user/passkeys`. It uses the browser's WebAuthn JSON helpers (`PublicKeyCredential.parseCreationOptionsFromJSON`, `credential.toJSON()`), so no client library is needed. A browser without them isn't offered a passkey.
- The person has just chosen their password, so adding a passkey straight away doesn't ask for it again.
- **Not now** (or the close button) dismisses the offer for good (`DELETE /me/passkey-offer`). A failed or cancelled attempt says so and leaves the offer open.
- The offer is kept per person until it's used or dismissed, and it disappears once they have a passkey.

It's an optional integration (session-ui's manifest lists it under `optional`). To turn it on:

1. Add `Features::passkeys()` to `features` in `config/fortify.php`.
2. Run `laravel/passkeys`' migration (the `passkeys` table).
3. Make `App\Models\User` implement `Laravel\Fortify\Contracts\PasskeyUser` and use `Laravel\Fortify\PasskeyAuthenticatable`.

Without these, nothing is offered.

## Passkey sign-in and management

With the same three steps done, passkeys work beyond the offer:

- **Sign in.** The sign-in page shows "Sign in with a passkey" where the browser can use one (`PublicKeyCredential.parseRequestOptionsFromJSON`). It runs Fortify's login ceremony: options from `/passkeys/login/options`, the browser's `navigator.credentials.get()`, then the credential to `/passkeys/login`, with Remember me. Then it goes to the intended page. A cancelled prompt or a refused passkey says so on the card, and the password form is unchanged.
- **Only an active account signs in.** A passkey skips the password, so Laravel's `Validated` event, where Concierge refuses a deactivated account, never fires. session-ui registers the same refusal as passkeys' login check (`Passkeys::authorizeLoginUsing`). Anything that isn't a Concierge member with an active account is refused. If your app sets its own check, it replaces the kit's, so it must refuse an inactive account too.
- **Settings › Security › Passkeys** lists the person's own passkeys, oldest first, with when each was added and last used. From there they can:
  - add one (Fortify's registration, as in the offer);
  - rename one (`PATCH /me/security/passkeys/{id}`, up to 60 characters);
  - remove one with their current password (`DELETE /me/security/passkeys/{id}`), as for two-factor.

  Another person's passkey id is a 404. Adding and removing passkeys are recorded in the security log.

`composer test:passkeys` covers the sign-in page's endpoints, the active-account check, the list, renaming and removing (ownership, password, the log), and the feature turned off. The WebAuthn ceremony itself is the browser's, and `test:onboarding-js` checks the client side of it with a stand-in.

## Tenant invitation link

A tenant invitation asks someone to own a new workspace. Concierge's `InviteTenant` issues it, and a platform owner sends it. The kit serves the link at `/invite/{token}` (a 43-character token) when the host turns the route group on:

```php
// config/kit.php
'routes' => ['session-ui' => ['tenant-invitations' => true]],
```

It is off by default because it adds public routes. When it is on, the kit points Concierge's tenant invitation emails at the link.

**What it needs from the host:** `Concierge::provisionWorkspaceUsing()`, which creates and names the workspace when the invitation is accepted. To show that name before acceptance, tell the page what it will be with `TenantInvites::nameUsing(fn (TenantInvitation $invitation): ?string => ...)`. Without it, the page shows the product's name. The invitee doesn't choose the name. The provisioner receives the invitation, so a later version that lets them choose can read the choice from it.

**Where it lands:** by default the new workspace's home with workspace-ui, else `fortify.home`. A host that sends new tenants elsewhere sets `TenantInvites::landUsing(fn ($workspace, $user) => '/@'.$workspace->slug.'/presentations')`. The path is carried through the welcome steps. Only a same-site path counts: an empty value, another host, `//host` or a non-HTTP scheme keeps the default.

**How the link behaves:**
- The page is the kit's invitation page, with every state decided by Concierge.
- A guest who must sign in, register or verify is sent back to the invitation afterwards (`url.intended`).
- `GET` and `POST /invite/{token}/register` (guests only) serve only an invitation whose address has no account. Any other state goes back to the invitation.
- The account is created already verified (opening the emailed link proves the address), signed in, and the invitation is accepted straight away.
- `POST /invite/{token}/accept` (signed in, active) accepts for an existing account.
- Every response is `Cache-Control: no-store, private` and `Referrer-Policy: no-referrer`, because the token is in the URL.
- Concierge's limiters apply: `concierge-tenant-invitation-inspect` on the page and the register form, and `concierge-tenant-invitation-accept` on both posts. A refusal reads "Too many attempts with this invitation. Wait a minute, then try again." and keeps `Retry-After`.

## Checks

`composer test:onboarding` covers the policy, the breach message, one email for an invited sign-up, every invite path verifying the address, change password, password reset (and sign in filled in with the reset address afterwards), password confirmation, and the offer's presence and dismissal. `composer test:onboarding-js` covers the rules list, the fields that show it, and the passkey ceremony. Neither runs a browser.
