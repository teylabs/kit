<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Middleware as InertiaMiddleware;
use Inertia\ResponseFactory;
use InvalidArgumentException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Laravel\Fortify\Contracts\PasswordResetResponse;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Passkeys;
use Tey\Concierge\Concierge;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\LocalAuth\LocalLogin;
use Tey\Concierge\Registration\Registration;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Defaults;
use Tey\Kit\Features\Core\EnvironmentIndicator;
use Tey\Kit\Features\Core\Kit;
use Tey\Kit\Features\Core\KitShares;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Core\Resolved;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Core\ViewModels\PageLayouts;
use Tey\Kit\Features\Core\Workbench\WorkbenchPreferences;
use Tey\Kit\Features\SessionUi\Account\SecurityLog;
use Tey\Kit\Features\SessionUi\Account\SignedInDevices;
use Tey\Kit\Features\SessionUi\Contracts\ConfirmPasswordCancelUrl;
use Tey\Kit\Features\SessionUi\Fortify\NeutralResetLinkResponse;
use Tey\Kit\Features\SessionUi\Fortify\PasswordConfirmed;
use Tey\Kit\Features\SessionUi\Fortify\ResetPassword;
use Tey\Kit\Features\SessionUi\Fortify\SignInAfterReset;
use Tey\Kit\Features\SessionUi\Fortify\SignInDefaults;
use Tey\Kit\Features\SessionUi\Fortify\UpdatePassword;
use Tey\Kit\Features\SessionUi\Fortify\UpdateProfile;
use Tey\Kit\Features\SessionUi\Http\Middleware\MatchPageUser;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\SessionUi\Http\Middleware\PrepareKitRequest;
use Tey\Kit\Features\SessionUi\Http\Middleware\KeepFlashForThePage;
use Tey\Kit\Features\SessionUi\Http\Middleware\RefreshTimezone;
use Tey\Kit\Features\SessionUi\Http\Middleware\RequireTwoFactor;
use Tey\Kit\Features\SessionUi\Http\Middleware\TrackSignedInDevice;
use Tey\Kit\Features\SessionUi\Models\SecurityEvent;
use Tey\Kit\Features\SessionUi\Models\UserAvatar;
use Tey\Kit\Features\SessionUi\Notifications\AccountMail;
use Tey\Kit\Features\SessionUi\Operations\DeleteAccount;
use Tey\Kit\Features\SessionUi\Policies\UserAvatarPolicy;
use Tey\Kit\Features\SessionUi\ViewModels\ChallengeViewModel;
use Tey\Kit\Features\SessionUi\ViewModels\ConfirmPasswordViewModel;
use Tey\Kit\Features\SessionUi\ViewModels\LoginViewModel;
use Tey\Kit\Features\SessionUi\ViewModels\RegisterViewModel;
use Tey\Kit\Features\SessionUi\ViewModels\ResetPasswordViewModel;
use Tey\Kit\Features\SessionUi\Welcome\Onboarding;
use Tey\Kit\Features\Shell\ShellSource;

final class SessionUiProvider extends ServiceProvider implements Contributes
{
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        // The auth pages and the flows around them (the welcome steps, avatars, switching account, Security). The workspace pages, the account pages, the dashboard
        // and the invitation link are workspace-ui's, so a host can adopt session-ui with only core and shell for its sign-in; such a host may turn the account home on.
        // `kit.routes.session-ui.<group> => false` switches one group off (SessionUiRoutes); an unknown key or a non-boolean stops the boot here.
        SessionUiRoutes::validate();
        $registry->routes(__DIR__.'/routes/session.php', 'web', $routes);
        // The session check, for a kit form whose save came back 419 (SessionStatusController): at `kit.routes.session-ui.check_path` (`/session`, checked
        // by validate() above; a host route at that path stops the boot as the routes load, one that answers it first is logged), with the deprecated /kit/session beside it for one release; never prefixed or renamed, but behind session-ui's middleware (a
        // host's noindex header, say), and left out with the rest when session-ui's routes are.
        $registry->routes(__DIR__.'/routes/kit-session.php', 'web', ['enabled' => $routes['enabled'] ?? true, 'middleware' => $routes['middleware'] ?? []]);
        // Profile, Password and Security as personal sections, on a host without workspace-ui that turns the account home on (workspace-ui registers them otherwise).
        if (! in_array('workspace-ui', $features, true) && SessionUiRoutes::on('account')) {
            AccountRoutes::sections($registry);
        }
        $registry->focusRoutes('account.switch', 'verification.*', 'focus.*');
        // The kit's error page, with or without workspace-ui (ErrorPages): a host's own errorPages() renderer wins. A bad kit.errors.home_url or guest_home_url stops the boot here.
        // Only while the app's build has the page: without it, errors keep their status as Laravel's own response rather than becoming a 500.
        ErrorPages::homeUrl();
        ErrorPages::guestHomeUrl();
        $registry->defaultErrorPages(ErrorPages::render(...), ErrorPages::built(...));
        // A person's own 12- or 24-hour clock, for core's Clock (the `kitClock` share core makes on every page, and server-built times).
        $registry->userClockUsing(fn (int $userId): ?string => ClientClock::own($userId));
    }

    public function register(): void
    {
        // The kit's own domain models and tables, until the app names its own in kit.models and kit.tables (Kit::model(), Kit::table()).
        Kit::defaults(['security_event' => SecurityEvent::class], []);
        Defaults::apply($this->app, 'fortify', 'laravel/fortify');
        // Registration off unless the app's own config/fortify.php lists it, rate-limited sign-in and noindex on Fortify's routes, whatever Fortify config the
        // app has (SignInDefaults): settled once every provider has registered, before Fortify defines its routes; an app's own limiters win.
        $this->app->booting(fn () => SignInDefaults::settle($this->app));
        $this->app->booted(fn () => SignInDefaults::defineLimiters());
        Defaults::apply($this->app, 'inertia', 'inertiajs/inertia-laravel');
        // The shared `shell` prop (the shell feature's share) is built by the PageShell: the focus shell, avatars and, with workspaces, the switcher and navigation.
        $this->app->bind(ShellSource::class, PageShell::class);
        // A page's layout (section navigation, heading, document title, breadcrumbs) is built for the request in the shell. Bound here, not in boot, so a host's
        // own PageLayouts bound in its register() wins (before core's plain fallback, FeaturesServiceProvider's bindIf).
        $this->app->bindIf(PageLayouts::class, SessionUiPageLayouts::class);
        // Cancel on the confirm-password page: a host's own binding wins.
        $this->app->bindIf(ConfirmPasswordCancelUrl::class, ConfirmPasswordCancel::class);
        // The welcome steps' person and workspace are the request's: Octane and the queue worker forget scoped instances between requests and jobs.
        $this->app->scoped(Onboarding::class);
        // kit:preflight's advisory: the kit's error page is the app's (no errorPages() renderer of its own) but was never scaffolded, or isn't in the build.
        $this->app->instance('kit.error-page-missing', fn (): bool => ! app(Registry::class)->hasOwnErrorPage() && ErrorPages::missing());
        // kit:preflight's gate: GET check_path answered by a 404 or an HTML page (another route shadows the session check, so a 419 is never retried).
        $this->app->instance('kit.session-check', fn (): ?array => SessionUiRoutes::probeCheck());
        // kit:preflight's gate in production: a Fortify two-factor setup route without `password.confirm` (an app's own copy; SignInDefaults puts it on Fortify's).
        $this->app->instance('kit.two-factor-unconfirmed', fn (): array => SignInDefaults::unconfirmedTwoFactorRoutes($this->app->make('router')));
        // kit:preflight's advisory: account deletion is on with no workspace purge bound, so anyone who owns a workspace alone (every new person) is refused.
        $this->app->instance('kit.account-delete-workspace-purge-missing', fn (): bool => Kit::enabled('workspaces') && DeleteAccount::workspacePurgeMissing());
    }

    /** The signed-in person's id for the page shares (`pageSession`, `kitSession`); null for a guest. */
    private static function pageUser(): mixed
    {
        return Users::is($user = request()->user('web')) ? $user->getAuthIdentifier() : null;
    }

    /** @return ?array{url: string, email: string} Concierge's local sign-in offer, as the login page takes it; null when Concierge is not booted or offers none. */
    /** The "Create an account" link on sign in: while Fortify's registration feature is on and anyone may register (Concierge's open mode, where Concierge is installed). */
    private static function registerLink(): ?string
    {
        if (! Features::enabled(Features::registration())) {
            return null;
        }

        return ! class_exists(Registration::class) || Registration::open() ? '/register' : null;
    }

    private static function localLogin(): ?array
    {
        if (! app()->bound(LocalLogin::class)) {
            return null;
        }
        $offer = app(LocalLogin::class)->offer();

        return $offer === null ? null : ['url' => $offer->url, 'email' => $offer->email];
    }

    public function boot(): void
    {
        // The account home's switch is for a host without workspace-ui, whose account pages are always its own: there it would switch nothing, so it stops
        // the boot. Read from kit.features here, not the Registry, so it stops a cached boot too (cached routes leave the Registry unbuilt until a request needs it).
        if (in_array('workspace-ui', (array) config('kit.features', []), true) && array_key_exists('account', (array) config('kit.routes.session-ui', []))) {
            throw new InvalidArgumentException('kit.routes.session-ui.account is for a host without workspace-ui; workspace-ui always serves the account pages. Remove the key.');
        }
        // The account pages link to themselves at /me (the account menu, the sections, Profile's clock and photo, Security's forms), so the account home under a
        // route prefix would 404 from its own links: refused rather than served half-working.
        if (config('kit.routes.session-ui.account') === true && (string) config('kit.routes.session-ui.prefix', '') !== '') {
            throw new InvalidArgumentException('kit.routes.session-ui.account needs session-ui\'s routes at the root: the account pages link to /me. Remove kit.routes.session-ui.prefix or the account key.');
        }
        // A bad kit.routes.session-ui.check_path stops a cached boot too (contribute() checks it otherwise): the `pageSession` share sends it to every page.
        SessionUiRoutes::checkPath();
        // Stored rows name these models by alias, never by class, whichever class config names (kit.models).
        Kit::aliases('security_event');
        // The kit's password policy (PasswordPolicy): 8 characters, not breached, no composition rules. A host's own Password::defaults() boots later and wins.
        Password::defaults(fn () => PasswordPolicy::default());
        // A host that turns on the tenant invitation link gets its emails pointing at it: Concierge delivers a tenant invitation only once it has a URL.
        if (SessionUiRoutes::on('tenant-invitations')) {
            Resolved::configure($this->app, Concierge::class, fn (Concierge $concierge) => $concierge->tenantInvitationUrlUsing(fn ($invitation, string $token): string => TenantInvites::url($token)));
        }
        // session-ui's props join the host's own HandleInertiaRequests through KitShares: shared here and put back by core's StartKitRequest on every web
        // request, so a flush (pest-plugin-browser's, before each request) can't drop them, and never over a key the host shares. Each is a closure
        // evaluated when a page renders, so nothing resolves at boot and no value outlives its request (under Octane too). `kitUi` and `kitToasts` are
        // core's (KitServiceProvider), `shell` is the shell feature's (ShellProvider, built by the bound ShellSource, the PageShell below): one producer each.
        KitShares::provide([
            'environment' => fn (): ?array => EnvironmentIndicator::current(),
            'kitPassword' => fn (): array => PasswordPolicy::client(),
            'passkeyOffer' => fn (): ?array => SessionUiRoutes::on('passkey-offer') ? PasskeyOffer::shared(request()->user('web')) : null,
            // The viewer's timezone for timed values (DateTime, the pickers): a calendar date never uses it.
            'kitTimezone' => fn (): string => ClientTimezone::forViewer(request()),
            // Who and where this page was rendered for: the user's id (null for a guest), and the workspace ResolveWorkspace resolved for it (null on a
            // personal page). The kit's client sends both back on every write (X-Page-User, X-Page-Workspace), and a mismatch is refused 409
            // (StalePage); a kit form whose save came back 419 asks GET `path`?as=<user> (the session check, null while session-ui's routes are off)
            // whether that same person is still signed in before it retries. Like every kit prop it yields to a host's own `pageSession`, and then the
            // check fails open: the client sends no ids it can't read, and a 419 asks nothing.
            'pageSession' => fn (): array => ['user' => self::pageUser(), 'workspace' => request()->attributes->get('kit.page_workspace'), 'path' => config('kit.routes.session-ui.enabled', true) !== false ? SessionUiRoutes::checkPath() : null],
            // Deprecated: the same ids under the name before 0.187, for a tab still running 0.186's client (a host whose Inertia asset version didn't
            // change, so its visits keep that client), which reads `kitSession` and sends X-Kit-Page-*. Removed in the next release with those aliases.
            'kitSession' => fn (): array => ['user' => self::pageUser(), 'workspace' => request()->attributes->get('kit.page_workspace')],
            // The page each of the viewer's workspaces opens on (PageShell::landings()), as `{id, url}`: an optional prop, never in a page's own response,
            // asked for by the switcher's partial reload when it opens (pages/Workspace/Partials/workspaceLandings.ts), so a page costs the same with any number.
            'kitSwitcherLandings' => Inertia::optional(fn (): array => array_map(fn (int $id, ?string $url): array => ['id' => $id, 'url' => $url], array_keys($landings = app(PageShell::class)->landings(request())), $landings)),
        ]);
        // Inertia::modal() names the tab on a direct visit (ModalPage); after every provider has booted, so it replaces inertiaui/modal's own macro.
        $this->app->booted(fn () => ResponseFactory::macro('modal', fn ($component, $props = []): ModalPage => new ModalPage($component, $props)));
        // Middleware joins `web` through the HTTP kernel, which owns the groups: the router's are rebuilt from it on every kernel change, so a push
        // to the router alone is dropped by the next appendMiddlewareToGroup. Core's StartKitRequest already runs first in `web` (CoreProvider); it is not
        // added again here. The registry's late hooks run once the session has started (PrepareKitRequest).
        $kernel = $this->app->make(Kernel::class);
        $kernel->appendMiddlewareToGroup('web', PrepareKitRequest::class);
        // Each signed-in session's device row, and a device signed out elsewhere cut off on its next request (SignedInDevices). A bad kit.devices stops the boot.
        SignedInDevices::validate();
        $kernel->appendMiddlewareToGroup('web', TrackSignedInDevice::class);
        // A write from a page drawn for another person (someone else signed in in another tab) is refused 409 before any route runs (MatchPageUser, StalePage).
        $kernel->appendMiddlewareToGroup('web', MatchPageUser::class);
        // kit.two_factor.required: a signed-in person without a confirmed authenticator goes to Security first (RequireTwoFactor; off by default, a no-op then).
        $kernel->appendMiddlewareToGroup('web', RequireTwoFactor::class);
        // Inertia still needs one middleware for the root view and asset version: the host's own, or, when its `web` group has none, the kit's plain one.
        $inertia = array_filter($kernel->getMiddlewareGroups()['web'] ?? [], fn (mixed $middleware): bool => is_string($middleware) && is_a(explode(':', $middleware)[0], InertiaMiddleware::class, true));
        if ($inertia === []) {
            $kernel->appendMiddlewareToGroup('web', HandleInertiaRequests::class);
        }
        // The browser's zone, kept up to date until the person confirms theirs. `tz` is set by script in the browser, so it is read as it is: never encrypted, and validated on use.
        $kernel->appendMiddlewareToGroup('web', RefreshTimezone::class);
        // A visit's flash (its toast) waits for the page it was meant for: a background fetch on the same session passes it on (KeepFlashForThePage).
        $kernel->appendMiddlewareToGroup('web', KeepFlashForThePage::class);
        EncryptCookies::except([ClientTimezone::COOKIE]);
        // Sign-in lands on the kit's home, `kit.home`: with workspace-ui the workspace the person last used (else the list), without it (an auth-only app)
        // the app's own home. An app's own config/fortify.php decides for itself.
        if (! $this->app->configurationIsCached() && ! is_file($this->app->configPath('fortify.php'))) {
            config(['fortify.home' => (string) config('kit.home', '/')]);
        }
        // Likewise Concierge (with workspaces) sends a person with no workspace to the no-workspace page, which is workspace-ui's: auth-only, it is the app's home.
        // The cached-config test first: after `optimize` it settles this without building the Registry (kit#949).
        if (! $this->app->configurationIsCached() && ! is_file($this->app->configPath('concierge.php')) && $this->app->make(Registry::class)->adopts('workspaces') && ! $this->app->make(Registry::class)->adopts('workspace-ui')) {
            config(['concierge.workspaces.no_workspace_url' => (string) config('kit.home', '/')]);
        }
        // The one-click local sign-in is Concierge's to offer (LocalLogin decides the environment, the config and the route): null without Concierge.
        // Registration is Fortify's `registration` feature (off by the kit's defaults: accounts come from invitations), gated by Concierge's registration mode
        // (closed by the kit's defaults; closed makes /register a 404). With both on, /register is the kit's Auth/Register page, posting to Fortify, which creates
        // the account with the app's CreatesNewUsers action, and sign in links to it in Concierge's open mode only (Registration::open, its answer to that question).
        // The email is the old input's: the address just reset (SignInAfterReset), or the one a failed sign-in was tried with.
        Fortify::loginView(fn () => Inertia::render('Auth/Login/Page', new LoginViewModel('Sign in', session('status'), self::localLogin(), self::registerLink(), PasskeyOffer::signIn(), Features::enabled(Features::resetPasswords()) ? '/forgot-password' : null, is_string($email = old('email')) ? $email : null)));
        Fortify::registerView(fn () => Inertia::render('Auth/Register/Page', new RegisterViewModel('Create an account', status: session('status'))));
        // Password reset by emailed link (Fortify's resetPasswords): asking for the link, then choosing the new password under the kit's policy.
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Auth/ForgotPassword/Page', new ChallengeViewModel('Reset your password', session('status'))));
        // Either answer to a reset-link request is the same neutral one, so the form never tells whether an address has an account. Only Fortify's own
        // responses are replaced, when resolved, so a host's binding wins whichever provider registers or boots first.
        foreach ([SuccessfulPasswordResetLinkRequestResponse::class, FailedPasswordResetLinkRequestResponse::class] as $contract) {
            $this->app->extend($contract, fn (object $response): object => NeutralResetLinkResponse::replaces($response) ? new NeutralResetLinkResponse : $response);
        }
        // A reset lands on sign in with its address filled in (SignInAfterReset, as old input); a host's own PasswordResetResponse wins, as above.
        $this->app->extend(PasswordResetResponse::class, fn (object $response): object => SignInAfterReset::replaces($response) ? new SignInAfterReset($response) : $response);
        Fortify::resetPasswordView(fn ($request) => Inertia::render('Auth/ResetPassword/Page', new ResetPasswordViewModel('Choose a new password', (string) $request->route('token'), (string) $request->query('email', ''), session('status'))));
        // Password confirmation (Fortify's password.confirm): Cancel is the bound ConfirmPasswordCancelUrl's (the kit's ConfirmPasswordCancel unless the host binds
        // its own); confirming returns to the intended URL only when it is on the app (SafeRedirect, in PasswordConfirmed).
        Fortify::confirmPasswordView(fn ($request) => Inertia::render('Auth/ConfirmPassword/Page', new ConfirmPasswordViewModel('Confirm your password', $this->app->make(ConfirmPasswordCancelUrl::class)->resolve($request))));
        $this->app->singleton(PasswordConfirmedResponse::class, PasswordConfirmed::class);
        // A Workbench's layout is remembered per person and workbench key (user_state), saved through the kit's endpoint.
        $this->app->bind(WorkbenchPreferences::class, UserWorkbenchPreferences::class);
        Gate::policy(UserAvatar::class, UserAvatarPolicy::class);
        // The account pages use Fortify's actions: its profile and password updates are the kit's, and the guest pages it asks for are the kit's.
        $this->app->singleton(UpdatesUserProfileInformation::class, UpdateProfile::class);
        $this->app->singleton(UpdatesUserPasswords::class, UpdatePassword::class);
        $this->app->singleton(ResetsUserPasswords::class, ResetPassword::class);
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactor/Page', new ChallengeViewModel('Two-factor verification')));
        Fortify::verifyEmailView(fn () => Inertia::render('Auth/VerifyEmail/Page', new ChallengeViewModel('Verify your email address', session('status'), request()->user()?->email)));
        SecurityLog::listen($this->app->make('events'));
        SignedInDevices::listen($this->app->make('events'));
        // On the database session driver, once after upgrading: a row for each session signed in before 0.23.
        $this->commands([BackfillDevicesCommand::class]);
        // A passkey signs in without a password, so Laravel's Validated event (where Concierge refuses a deactivated account) never fires: the same refusal is
        // passkeys' login check. Fails closed: anything that is not a Concierge member with an active account is refused. An app that sets its own check replaces this one, so it must refuse an inactive account too.
        if (class_exists(Passkeys::class)) {
            Passkeys::authorizeLoginUsing(fn ($request, $user): bool => $user instanceof Member && RequestMemo::account($user)->isActive());
        }
        // Fortify's password reset and email check mail are the kit's: its copy, sentence-case buttons, no manage-notifications link, links on app.url.
        AccountMail::register();
        Relation::morphMap(['user-avatar' => UserAvatar::class, 'kit-user-avatar' => UserAvatar::class]);
    }
}
