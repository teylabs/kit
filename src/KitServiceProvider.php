<?php

namespace Tey\Kit;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as KernelContract;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Image\ImageManager;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Tey\Kit\Features\Core\Clock;
use Tey\Kit\Features\Core\Http\McpRoute;
use Tey\Kit\Features\Core\Kit;
use Tey\Kit\Features\Core\KitShares;
use Tey\Kit\Features\Core\Toast;
use Tey\Kit\Support\MiddleTruncate;
use Tey\Kit\Testing\ToastAssertions;
use Throwable;

final class KitServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Media is the kit's own, not a feature, so no feature provider registers its upload model: Kit::model('media_upload') resolves through here.
        Kit::defaults(['media_upload' => Media\Models\MediaUpload::class], []);
        // Turnstile checks go through teylabs.com's verify endpoint (docs/turnstile.md); tests bind FakeTurnstileVerifier.
        $this->app->bindIf(Turnstile\TurnstileVerifier::class, Turnstile\HttpTurnstileVerifier::class);
    }

    public function boot(): void
    {
        // The kit never depends on the host's tey/mod layout: the features boot the same under any layout, and nothing is scaffolded on boot.
        // The kit's UI copy (lang/en/ui.php) as `kit::ui`, shared with every page as `kitUi` for the Vue side; lazy, so only a rendered page reads it.
        // Lazy closures through KitShares: shared now and put back on every web request after a flush, never over a key the host shares.
        $this->loadTranslationsFrom(dirname(__DIR__).'/lang', 'kit');
        // A label cut in the middle to a character count, for a model's own label (MiddleTruncate::cut); a host's own macro of the name wins.
        MiddleTruncate::macro();
        if (class_exists(Inertia::class)) {
            KitShares::provide([
                'kitUi' => fn (): array => (array) trans('kit::ui'),
                // Where the shell's Toaster sits (`kit.toasts.position`); an unknown value is `auto`.
                'kitToasts' => fn (): array => Toast::shared(),
                // Money and percent defaults for InputNumber and Amount: the configured currency (`kit.currency`, null when unset) and the app locale as a BCP 47 tag.
                'kitNumber' => fn (): array => ['currency' => config('kit.currency') ?: null, 'locale' => str_replace('_', '-', (string) app()->getLocale())],
                // The viewer's clock for times of day (DateTime, the time inputs): `12h`, `24h`, or `auto`, the locale's own. On every page, guest and public too.
                'kitClock' => fn (): string => Clock::shared(),
            ]);
        }
        // A missing file under the Vite build directory is a plain 404 before routing, so the `web` group (session, XSRF cookie) never runs for it.
        $this->callAfterResolving(KernelContract::class, function (mixed $kernel): void {
            if ($kernel instanceof HttpKernel) {
                $kernel->prependMiddleware(Http\MissingBuildAsset::class);
            }
        });
        $this->registerMcpJsonErrors();
        $this->registerImageDriver();
        // assertToast() / assertNoToasts() for an app's tests, after every provider has booted, so they take precedence over inertiaui/notifications' own (docs/toasts.md#testing).
        if (class_exists(TestResponse::class)) {
            $this->app->booted(fn () => ToastAssertions::register());
        }
        $this->commands([Console\BrandCommand::class, Console\BrandMigrateCommand::class, Console\ScaffoldCommand::class, Media\Console\PruneUploadsCommand::class]);
        // Off by default: a host opts in with `kit.media.prune_schedule` (true for daily at 03:00, or a cron expression). A malformed one refuses to boot.
        Media\Console\PruneUploadsCommand::cron();
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => Media\Console\PruneUploadsCommand::schedule($schedule));
    }

    /**
     * Every exception on an MCP route renders as JSON, whatever the request accepts: Laravel would answer one not asking for JSON (one that accepts anything,
     * or sends no Accept, as Slack does) with the login redirect or an HTML error page, and the assistant would never see the challenge or the error. So a guest
     * gets the 401 that carries the challenge, and a 404, 405 or 500 gets Laravel's own JSON body, the one a client asking for JSON already gets (only "Server
     * Error" for a 500 while app.debug is off). An MCP route is any route laravel/mcp's challenge middleware runs on (every `Mcp::web()` POST route, the kit's or
     * the app's own, at any path), so it needs no mcp feature and no config. Every other route keeps the app's own rule (`shouldRenderJsonWhen`), else Laravel's.
     */
    private function registerMcpJsonErrors(): void
    {
        if (! class_exists(AddWwwAuthenticateHeader::class)) {
            return;
        }
        $this->callAfterResolving(ExceptionHandler::class, function (mixed $handler): void {
            if (! $handler instanceof Handler) {
                return;
            }
            // The app's own rule, set in bootstrap/app.php before the kit boots; the handler has no getter for it.
            $own = (fn (): mixed => $this->shouldRenderJsonWhenCallback)->call($handler);
            $handler->shouldRenderJsonWhen(fn (Request $request, Throwable $e): bool => McpRoute::matches($request) || (is_callable($own) ? (bool) $own($request, $e) : $request->expectsJson()));
        });
    }

    /**
     * The `kit-imagick` driver for Laravel's image API (docs/images.md), registered when the framework has the API and ext-imagick is loaded.
     * It becomes `images.default` while that is still the framework's `gd` and `kit.images.default` is on (the default).
     */
    private function registerImageDriver(): void
    {
        if (! class_exists(ImageManager::class) || ! extension_loaded('imagick')) {
            return;
        }
        $this->callAfterResolving('image', function (ImageManager $images): void {
            $images->extend(Media\Images\SizedImagickDriver::NAME, fn (): Media\Images\SizedImagickDriver => Media\Images\SizedImagickDriver::fromConfig());
        });
        if (config('kit.images.default', true) && config('images.default', 'gd') === 'gd') {
            config(['images.default' => Media\Images\SizedImagickDriver::NAME]);
        }
    }
}
