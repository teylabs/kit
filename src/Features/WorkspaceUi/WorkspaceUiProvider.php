<?php

namespace Tey\Kit\Features\WorkspaceUi;

use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;
use Laravel\Fortify\Http\Responses\TwoFactorLoginResponse as FortifyTwoFactorLoginResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Http\Responses\PasskeyLoginResponse as PasskeysPasskeyLoginResponse;
use Tey\Concierge\Concierge;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Resolved;
use Tey\Kit\Features\Shell\NotificationCentre;
use Tey\Kit\Features\SessionUi\Dashboard\ActivityWidget;
use Tey\Kit\Features\SessionUi\Dashboard\PeopleWidget;
use Tey\Kit\Features\SessionUi\Dashboard\SetupWidget;
use Tey\Kit\Features\SessionUi\Dashboard\YouWidget;
use Tey\Kit\Features\SessionUi\HiddenGrants;
use Tey\Kit\Features\SessionUi\Notifications\ReplaceConciergeInvitation;
use Tey\Kit\Features\SessionUi\PageShell;
use Tey\Kit\Features\SessionUi\PageTitle;
use Tey\Kit\Features\SessionUi\PlaceholderRoutes;
use Tey\Kit\Features\SessionUi\Search\PeopleSearch;
use Tey\Kit\Features\SessionUi\Search\Searches;
use Tey\Kit\Features\SessionUi\Search\SettingsSearch;
use Tey\Kit\Features\SessionUi\SettingsHome;
use Tey\Kit\Features\SessionUi\ViewModels\ErrorViewModel;
use Tey\Kit\Features\WorkspaceUi\Fortify\PasskeySignedInResponse;
use Tey\Kit\Features\WorkspaceUi\Fortify\SignedInResponse;

/**
 * The workspace pages session-ui owned before the split: the kit's home and the dashboard, search, the settings and account landing pages, People,
 * the account pages (`/me`), the placeholders, the error page and the no-workspace page; and since 0.6.0 the invitation link (its page, acceptance,
 * the branded invitation email and Concierge's invitation URL), the workspace-timezone welcome step and the first-run demo's sign-in. Their classes keep their `SessionUi` names, and their
 * routes keep session-ui's names and `kit.routes.session-ui` options (the composition root passes them), so a host that had them sees the same routes. Requires session-ui, which
 * is the sign-in alone without it.
 */
final class WorkspaceUiProvider extends ServiceProvider implements Contributes
{
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        // A user with exactly one reachable workspace has nothing to choose on the list: it opens that workspace at its first page.
        // The invitation link is a focus page, as it was under session-ui.
        $registry->focusRoutes('invitations.*');
        $registry->routes(__DIR__.'/routes/workspace.php', 'web', $routes)
            ->navigation('dashboard.read', 'Dashboard', '', order: -10, active: '')
            ->abilities(['dashboard.read' => 'workspace.dashboard', 'members.manage' => 'workspace.settings', Searches::ABILITY => 'workspace.search'])
            // Global search is opt-in: workspace.search is off until `kit.capabilities` (or an operator, per workspace) switches it on.
            // members.manage is gated on workspace.settings, so workspace-ui declares it too: a host without the settings feature still has People.
            ->capabilities(['workspace.dashboard', 'workspace.search', 'workspace.settings'])
            // The narrow token scope a connection asks for to read the dashboard over MCP (Dashboard\ReadDashboard), as settings.read is for settings.
            ->scopes(['dashboard.read' => 'Read the workspace dashboard', Searches::ABILITY => 'Search the workspace'])
            ->settingsSection('workspace', 'people', 'People', 'Who belongs to this workspace, their roles, and who is invited.', 'members.manage', 'Workspace', 0, 'users', keywords: ['members', 'invite', 'team', 'roles', 'users', 'permissions'])
            ->settingsSection('personal', 'profile', 'Profile', 'Your name, email address and photo.', null, 'Account', -20, 'user', keywords: ['name', 'email', 'avatar', 'photo', 'account'])
            ->settingsSection('personal', 'password', 'Password', 'Change your password.', null, 'Account', -15, 'key-round', keywords: ['change', 'reset', 'login', 'sign in'])
            ->settingsSection('personal', 'security', 'Security', 'Two-factor authentication, signed-in devices and your security log.', null, 'Account', -10, 'shield-check', keywords: ['2fa', 'mfa', 'two-factor', 'sessions', 'devices', 'passkey', 'log'])
            // The danger zone, last in each list. Delete workspace is listed to those who manage members; only the owner may open it (an admin gets 403).
            ->settingsSection('workspace', 'delete', 'Delete workspace', 'Delete this workspace and everything in it, for everyone.', 'members.manage', 'Danger zone', 1000, keywords: ['remove', 'close', 'destroy', 'erase'])
            ->settingsSection('personal', 'delete', 'Delete account', 'Delete your account and leave every workspace.', null, 'Danger zone', 1000, keywords: ['remove', 'close', 'erase', 'gdpr']);
        // The notification centre's preferences (`kit.notification_centre.preferences`, docs/notification-centre.md): what reaches you, and how, in your own settings.
        if (NotificationCentre::preferences()) {
            $registry->settingsSection('personal', 'notifications', 'Notification preferences', 'Which notifications reach you, where, and how often.', null, 'Account', -5, 'bell', link: 'notifications/preferences', keywords: ['alerts', 'email', 'digest', 'push', 'devices', 'preferences', 'inbox']);
        }
        // The kit's generic widgets, each optional: `kit.dashboard.widgets` lists the ones the app keeps (all four by default). The setup banner is for everyone
        // who reads the dashboard, since it counts their own steps; SetupBanner adds the workspace's steps only for those who manage its settings.
        $kept = config('kit.dashboard.widgets', ['you', 'activity', 'people', 'setup']);
        foreach (['you' => [YouWidget::class, -30, 'dashboard.read'], 'activity' => [ActivityWidget::class, -20, 'members.manage'], 'people' => [PeopleWidget::class, -10, 'dashboard.read'], 'setup' => [SetupWidget::class, 1000, 'dashboard.read']] as $name => [$widget, $order, $ability]) {
            if (in_array($name, (array) $kept, true)) {
                $registry->widget('kit.'.$name, $widget, $order, $ability);
            }
        }
        // The kit's one generic search provider: the workspace's members. `kit.search.people` false leaves it out.
        if (config('kit.search.people', true)) {
            $registry->searchProvider('kit.people', PeopleSearch::class, 'dashboard.read', 'People', 100);
        }
        // The settings home's sections, found from the palette by the home's own rule (SettingsSearch), while the home is on.
        if (SettingsHome::enabled()) {
            $registry->searchProvider('kit.settings', SettingsSearch::class, 'dashboard.read', SettingsHome::title(), 90);
        }
        // Over its per-minute searches a person gets a 429, and over MCP the `rate_limited` refusal.
        $registry->errors([Searches::RATE_LIMITED => 429], [Searches::RATE_LIMITED => 'Too many searches. Wait a minute and try again.'])->mcpRefusalCodes([Searches::RATE_LIMITED]);
        $registry->workspaceOpener(function (Request $request): ?string {
            // Decided in each workspace, as the switcher's links are (the shell itself sends only the list).
            $reachable = array_values(array_filter(app(PageShell::class)->landings($request)));

            return count($reachable) === 1 ? $reachable[0] : null;
        });
        $registry->errorPages(function (string $code, int $status, ?string $message, Request $request) {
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
                : [$message ?? 'This request is unavailable. Your access or the resource may have changed.', '/me/workspaces', 'Return to your workspaces'];

            return Inertia::render('Workspace/Error/Page', new ErrorViewModel($label, $status, $message, $url, $action))->toResponse($request)->setStatusCode($status);
        });
    }

    public function register(): void
    {
        // What has been declared as placeholder routes is remembered per application, never per PHP process.
        $this->app->singleton(PlaceholderRoutes::class);
        // Sign-in (password, two-factor, passkey) goes straight to the person's home (SignedInResponse), in place of Fortify's and Laravel Passkeys' own responses only: an app's own binding wins.
        $this->app->extend(LoginResponse::class, fn (object $response): object => get_class($response) === FortifyLoginResponse::class ? new SignedInResponse : $response);
        $this->app->extend(TwoFactorLoginResponse::class, fn (object $response): object => get_class($response) === FortifyTwoFactorLoginResponse::class ? new SignedInResponse(twoFactor: true) : $response);
        if (interface_exists(PasskeyLoginResponse::class)) {
            $this->app->extend(PasskeyLoginResponse::class, fn (object $response): object => get_class($response) === PasskeysPasskeyLoginResponse::class ? new PasskeySignedInResponse : $response);
        }
    }

    public function boot(): void
    {
        // Hidden grants this Concierge can't apply stop the app here, never on a page (HiddenGrants::assertUsable()).
        HiddenGrants::assertUsable();
        // The invitation email is the kit's branded one (the inviter's name and personal message, a specific subject and preheader), swapped in for Concierge's plain one.
        $this->app->make('events')->listen(NotificationSending::class, [ReplaceConciergeInvitation::class, 'handle']);
        // The link in an invitation (mailed, or shown to the person who invited): the page that explains it and lets the invited person in.
        if (class_exists(Concierge::class)) {
            Resolved::configure($this->app, Concierge::class, fn (Concierge $concierge) => $concierge->invitationUrlUsing(fn ($invitation, string $token): string => url('/invitations/'.$token)));
        }
    }
}
