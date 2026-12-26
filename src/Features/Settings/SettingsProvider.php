<?php

namespace Tey\Kit\Features\Settings;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Spatie\LaravelSettings\Factories\SettingsRepositoryFactory;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Defaults;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\SchedulePace;
use Tey\Kit\Features\Settings\Console\RecheckMailDomainsCommand;
use Tey\Kit\Features\Settings\Integrations\Mcp\ReadMailIdentity;
use Tey\Kit\Features\Settings\Integrations\Mcp\ReadSettings;
use Tey\Kit\Features\Settings\Integrations\Mcp\ReadSetup;
use Tey\Kit\Features\Settings\Integrations\Mcp\UpdateSettings;
use Tey\Kit\Features\Settings\Mail\DnsLookup;
use Tey\Kit\Features\Settings\Mail\PlatformMail;
use Tey\Kit\Features\Settings\Mail\ResendSendingDomains;
use Tey\Kit\Features\Settings\Mail\SendingDomains;
use Tey\Kit\Features\Settings\Mail\SystemDnsLookup;
use Tey\Kit\Features\Settings\Mail\WorkspaceMailIdentity;
use Tey\Kit\Features\Settings\Setup\SetupChecks;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Mail\FluentMailMessage;
use Throwable;

final class SettingsProvider extends ServiceProvider implements Contributes
{
    public function register(): void
    {
        Defaults::apply($this->app, 'settings', 'spatie/laravel-settings');
        $this->app->bindIf(SendingDomains::class, ResendSendingDomains::class);
        $this->app->bindIf(DnsLookup::class, SystemDnsLookup::class);
    }

    public function boot(): void
    {
        // Workspace mail identity: every FluentMailMessage built inside a workspace takes its sender, address and reply-to from it.
        FluentMailMessage::resolveIdentityUsing(fn (?object $sender): ?array => WorkspaceMailIdentity::resolve($sender));
        // The platform's mail footer: an operator's saved mailing address and credit line over kit.brand's (Settings › Platform mail).
        FluentMailMessage::platformFooterUsing(fn (): array => PlatformMail::saved());
        // For core's deploy preflight: a saved credit link (no longer shown) or a saved credit line without the legal name.
        $this->app->instance('kit.platform-mail-warnings', fn (): array => PlatformMail::upgradeWarnings());
        // A workspace's first mail from the shared sending domain keeps its address, whatever its later slug. The mail has already gone, so a failed
        // write is reported and never fails the send (a retry would send it twice); the next mail tries again.
        // Just before a mail goes, a From on the shared domain that another workspace kept goes from the platform address instead (a mail resolved
        // before a rename and sent after another workspace kept that address). A failed check fails the send rather than risk it.
        Event::listen(MessageSending::class, fn (MessageSending $event) => WorkspaceMailIdentity::guard($event));
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            try {
                WorkspaceMailIdentity::remember($event);
            } catch (Throwable $error) {
                report($error);
            }
        });
        // Setup's queue row: when the newest job finished.
        Event::listen(JobProcessed::class, fn () => Cache::forever(SetupChecks::LAST_FINISHED, now()->getTimestamp()));
        // Custom sending domains waiting for DNS are re-checked in the background once the app sets kit.mail_identity.recheck; a pace faster than hourly refuses to boot.
        SchedulePace::of('kit.mail_identity.recheck');
        if ($this->app->runningInConsole()) {
            $this->commands([RecheckMailDomainsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => RecheckMailDomainsCommand::schedule($schedule));
    }

    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        SetupChecks::register($registry);
        $registry->routes(__DIR__.'/routes/settings.php', 'web', $routes)
            ->tools(in_array('mcp', $features, true) ? [ReadSettings::class, UpdateSettings::class, ReadMailIdentity::class, ReadSetup::class] : [])
            ->settingsSection('workspace', 'general', 'General', 'The workspace display name and timezone.', 'settings.read', 'Workspace', -10, 'sliders-horizontal', keywords: ['name', 'rename', 'timezone', 'locale', 'details'])
            ->settingsSection('workspace', 'email', 'Email sending', 'The sender name, from address, reply-to and sign-off of mail from this workspace.', 'settings.read', 'Workspace', -5, 'mail', keywords: ['smtp', 'sender', 'from', 'reply-to', 'domain', 'notifications', 'signature', 'sign-off', 'mailing address', 'footer'])
            // Listed for the platform's operators only (SettingsSections).
            ->settingsSection('workspace', 'platform-mail', 'Platform mail', 'The mailing address and credit line at the foot of the platform’s email.', PlatformMail::ABILITY, 'Platform', 950, 'mailbox', keywords: ['email', 'footer', 'credit', 'address', 'operator'])
            ->settingsSection('workspace', 'setup', 'Setup', 'What is set up, what is missing, and how to fix each: mail, media, security and the queue.', 'settings.write', 'Workspace', 900, 'gauge', keywords: ['status', 'health', 'configuration', 'queue', 'storage', 'checklist'])
            ->scopes(['settings.read' => 'Read workspace settings', 'settings.write' => 'Update workspace settings'])
            ->abilities(['settings.read' => 'workspace.settings', 'settings.write' => 'workspace.settings'])
            ->capabilities(['workspace.settings'])
            ->permission('workspace.settings.update', ['owner', 'admin'], 'workspace.settings', ['settings.write'])
            ->provisioning(function (object $workspace): void {
                $repository = SettingsRepositoryFactory::create();
                // A compatibility mirror only: General reads and renames the workspace's own name (WorkspaceProfile).
                $repository->createProperty(WorkspaceSettings::group(), 'display_name', '');
                $repository->createProperty(WorkspaceSettings::group(), 'timezone', (string) config('kit.workspaces.timezone', 'UTC'));
            })
            ->workspaceTimezoneUsing(
                fn (): string => WorkspaceSettings::current()->timezone,
                function (int $actorId, string $timezone): void {
                    DB::transaction(function () use ($actorId, $timezone): void {
                        $workspace = Workspaces::required();
                        $settings = WorkspaceSettings::current();
                        $settings->timezone = $timezone;
                        $settings->save();
                        Workspaces::query()->whereKey($workspace->getKey())->increment('settings_version');
                        app(Audit::class)->write($actorId, (int) $workspace->getKey(), 'workspace.settings.updated', ['fields' => ['timezone']]);
                    });
                },
            )
            ->errors(['stale_settings' => 409, 'stale_mail_identity' => 409, 'suppression_not_found' => 404], ['suppression_not_found' => 'That address no longer stops this sender: its emails already go.', 'stale_settings' => 'These settings changed since you opened the form. Reload and review the current values.', 'stale_mail_identity' => 'Email sending changed since you opened the form. Reload and review the current values.']);
    }
}
