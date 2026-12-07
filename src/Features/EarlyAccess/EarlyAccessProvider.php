<?php

namespace Tey\Kit\Features\EarlyAccess;

use Illuminate\Support\ServiceProvider;
use Tey\Kit\Features\Core\Contributes;
use Tey\Kit\Features\Core\Registry;
use Illuminate\Console\Scheduling\Schedule;
use Tey\Kit\Features\EarlyAccess\Console\HostnameCommand;
use Tey\Kit\Features\EarlyAccess\Console\PruneCommand;
use Tey\Kit\Features\EarlyAccess\Turnstile\HttpTurnstileVerifier;
use Tey\Kit\Features\EarlyAccess\Turnstile\TurnstileVerifier;

/**
 * Early access (docs/early-access.md): a public form the app places on any page (EarlyAccessForm), with fields from `kit.early_access.fields`, checked by
 * teylabs.com's shared Turnstile widget, kept in early_access_requests, told to every operator and answered with a branded thank-you. Opt-in.
 */
final class EarlyAccessProvider extends ServiceProvider implements Contributes
{
    public static function contribute(Registry $registry, array $features, array $routes): void
    {
        $registry->routes(__DIR__.'/routes/early-access.php', 'web', $routes);
    }

    public function register(): void
    {
        $this->app->bindIf(TurnstileVerifier::class, HttpTurnstileVerifier::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([HostnameCommand::class, PruneCommand::class]);
        }
        // Off by default: an app opts in with kit.early_access.retention_months.
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => PruneCommand::schedule($schedule));
    }
}
