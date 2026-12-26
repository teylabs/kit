<?php

namespace Tey\Kit\Features;

use Closure;
use Glhd\Gretel\Support\GretelServiceProvider;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Inertia\Inertia;
use RuntimeException;
use Tey\Concierge\Concierge;
use Tey\Kit\Brand;
use Tey\Kit\BrandConfig;
use Tey\Kit\BrandHead;
use Tey\Kit\BrandPreview;
use Tey\Kit\Dashboard\ReadDashboard;
use Tey\Kit\Features\Access\AccessProvider;
use Tey\Kit\Features\Core\CoreProvider;
use Tey\Kit\Features\Core\Deploy\CatalogSync;
use Tey\Kit\Features\Core\Deploy\HealthChecks;
use Tey\Kit\Features\Core\Deploy\PreflightCommand;
use Tey\Kit\Features\Core\ErrorPage;
use Tey\Kit\Features\Core\KitConcierge;
use Tey\Kit\Features\Core\QueryReportCommand;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Workspaces\Rls;
use Tey\Kit\Features\Core\ViewModels\PageLayouts;
use Tey\Kit\Features\Core\ViewModels\PlainPageLayouts;
use Tey\Kit\Features\Core\Workbench\NullWorkbenchPreferences;
use Tey\Kit\Features\Core\Workbench\WorkbenchPreferences;
use Tey\Kit\Features\Deliver\DeliverProvider;
use Tey\Kit\Features\EarlyAccess\EarlyAccessProvider;
use Tey\Kit\Features\Finalize\FinalizeProvider;
use Tey\Kit\Features\Mcp\McpProvider;
use Tey\Kit\Features\Notes\NotesProvider;
use Tey\Kit\Features\SessionUi\FirstRunDemoCommand;
use Tey\Kit\Features\SessionUi\SessionUiProvider;
use Tey\Kit\Features\Settings\SettingsProvider;
use Tey\Kit\Features\Shell\ShellProvider;
use Tey\Kit\Features\Workspaces\WorkspaceColumns;
use Tey\Kit\Features\Workspaces\WorkspacesProvider;
use Tey\Kit\Features\WorkspaceUi\WorkspaceUiProvider;
use Tey\Kit\Fonts;
use Tey\Kit\Mail\FluentMailMessage;
use Tey\Kit\Mail\InlineBrandImages;
use Tey\Kit\Mail\MailSuppressions;
use Tey\Kit\Mail\SuppressMailCommand;
use Tey\Kit\PassportKeys;
use Tey\Kit\Search\SearchWorkspace;

/**
 * The composition root: registers each adopted feature's provider, fills the Registry and loads each adopted feature's migrations
 * from the package, deferring to the app's own copies (PackageMigrator).
 *
 * The adopted features are `config('kit.features')` and nothing else; the request path never reads install history.
 */
final class FeaturesServiceProvider extends ServiceProvider
{
    /** @var list<string>|null the adopted features, once read */
    private ?array $features = null;

    /** Whether this process has logged UNSET. */
    private static bool $unsetLogged = false;

    public const UNSET = 'kit.features is not set, so no kit feature is registered. Since kit 0.18 the features come only from config/kit.php: list them there (kit:detach on 0.17.8 writes the list).';

    /** Feature id => [provider, required features], in canonical order; the graph matches the starter's FeatureGraphTest. */
    public const FEATURES = [
        'core' => [CoreProvider::class, []],
        'workspaces' => [WorkspacesProvider::class, ['core']],
        'access' => [AccessProvider::class, ['workspaces']],
        'settings' => [SettingsProvider::class, ['workspaces', 'access']],
        'shell' => [ShellProvider::class, ['core']],
        'session-ui' => [SessionUiProvider::class, ['core', 'shell']],
        'workspace-ui' => [WorkspaceUiProvider::class, ['workspaces', 'access', 'shell', 'session-ui']],
        'mcp' => [McpProvider::class, ['workspaces', 'access']],
        'notes' => [NotesProvider::class, ['workspaces', 'access', 'workspace-ui']],
        'finalize' => [FinalizeProvider::class, ['workspaces', 'access']],
        'deliver' => [DeliverProvider::class, ['workspaces', 'access', 'finalize']],
        'early-access' => [EarlyAccessProvider::class, ['workspaces']],
    ];

    /** The order features contribute in, which orders their routes, tools and navigation; kept from the starter. */
    private const CONTRIBUTIONS = ['core', 'workspaces', 'access', 'mcp', 'settings', 'shell', 'session-ui', 'workspace-ui', 'notes', 'finalize', 'deliver', 'early-access'];

    /**
     * The adopted features in canonical order. Unknown ids, duplicates and missing requirements are refused.
     *
     * One compatibility rule: session-ui owned the shell before shell was its own feature, so a `kit.features` list
     * that names session-ui without shell carries shell with it. Shell's provider shares the `shell` prop and adds no routes, except the notification centre's when the app turns it on.
     *
     * @param  list<string>|null  $ids
     * @return list<string>
     */
    public static function selected(?array $ids): array
    {
        $ids ??= [];
        if (count($ids) !== count(array_unique($ids))) {
            throw new RuntimeException('Adopt each feature once.');
        }
        if (in_array('session-ui', $ids, true) && ! in_array('shell', $ids, true)) {
            $ids[] = 'shell';
        }
        foreach ($ids as $id) {
            if (! isset(self::FEATURES[$id])) {
                throw new RuntimeException('Unknown feature: '.$id);
            }
            foreach (self::FEATURES[$id][1] as $required) {
                if (! in_array($required, $ids, true)) {
                    throw new RuntimeException('Feature '.$id.' requires feature '.$required);
                }
            }
        }

        return array_values(array_intersect(array_keys(self::FEATURES), $ids));
    }

    /**
     * Route options for one feature from `kit.routes.<id>`.
     *
     * @return array{enabled: bool, prefix: string, middleware: list<string>, name: string}
     */
    public static function routeOptions(string $id): array
    {
        $options = (array) config('kit.routes.'.$id, []);

        return ['enabled' => ($options['enabled'] ?? true) !== false, 'prefix' => (string) ($options['prefix'] ?? ''), 'middleware' => array_values((array) ($options['middleware'] ?? [])), 'name' => (string) ($options['name'] ?? '')];
    }

    /** @param list<string> $features adopted ids, already validated */
    public static function registry(array $features): Registry
    {
        $registry = (new Registry)->adopting($features);
        $origins = [];
        foreach (self::CONTRIBUTIONS as $id) {
            if (! in_array($id, $features, true)) {
                continue;
            }
            $before = $registry->abilityMap();
            // workspace-ui's routes were session-ui's before the split: they keep its names and `kit.routes.session-ui` options.
            self::FEATURES[$id][0]::contribute($registry, $features, self::routeOptions($id === 'workspace-ui' ? 'session-ui' : $id));
            $origins += array_fill_keys(array_keys(array_diff_key($registry->abilityMap(), $before)), $id);
        }
        // Fail closed: an ability on a capability no adopted feature declares is never defined in Pennant, so it would be a 404 for everyone.
        $registry->assertCapabilitiesDeclared($origins);
        // The dashboard's and search's MCP read tools span two features, so the composition root registers it once both have contributed.
        if (in_array('mcp', $features, true) && in_array('workspace-ui', $features, true)) {
            $registry->capabilityTools([ReadDashboard::class, SearchWorkspace::class]);
        }

        return $registry;
    }

    /** @return list<string> */
    private function features(): array
    {
        // Read once per provider: register and boot both need them.
        return $this->features ??= $this->resolveFeatures();
    }

    /**
     * `kit.features`, the only source of which features are on. Unset or empty registers nothing and logs an error once per process:
     * since 0.18 nothing reads the installed record, so an app that never wrote the list (kit:detach on 0.17.8 does) fails closed, visibly.
     *
     * @return list<string>
     */
    private function resolveFeatures(): array
    {
        $ids = config('kit.features');
        if ($ids === null || $ids === []) {
            if (! self::$unsetLogged) {
                self::$unsetLogged = true;
                $this->app->booted(fn () => $this->app->make('log')->error(self::UNSET));
            }

            return [];
        }

        return self::selected(is_array($ids) ? array_values($ids) : [$ids]);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/kit.php', 'kit');
        // mergeConfigFrom is one level deep, so an app's own `early_access` block would drop the kit's site key, verify URL and wording. Keys
        // the app leaves out or sets to null take the kit's, through every keyed level; a list (fields, mail paragraphs) the app gives replaces the kit's whole.
        $config = $this->app->make('config');
        if (is_array($earlyAccess = $config->get('kit.early_access'))) {
            $fill = function (array $kit, array $app) use (&$fill): array {
                foreach ($app as $key => $value) {
                    $kit[$key] = $value === null && isset($kit[$key]) ? $kit[$key] : (is_array($value) && is_array($kit[$key] ?? null) && ! array_is_list($value) && ! array_is_list($kit[$key]) ? $fill($kit[$key], $value) : $value);
                }

                return $kit;
            };
            $config->set('kit.early_access', $fill((require dirname(__DIR__, 2).'/config/kit.php')['early_access'], $earlyAccess));
        }
        // The brand resolves now, before any provider boots: config/brand.php, then the kit default (a KIT_BRAND_* variable still set is ignored and logged). An invalid colour throws
        // in local and testing, except under kit:brand:migrate (the way out of it), and anywhere else is logged and takes the
        // default. The log lines wait for boot.
        $lenient = $this->app->runningInConsole() && BrandConfig::lenientCommand((array) ($_SERVER['argv'] ?? []));
        $brandLogs = BrandConfig::resolve($this->app->make('config'), (string) $this->app->environment(), ! $lenient);
        if ($brandLogs !== []) {
            $this->app->booted(fn () => BrandConfig::log($this->app->make('log'), $brandLogs));
        }
        // Every page route declares a breadcrumb, so gretel's route macro must exist whether or not the host's package discovery found it.
        $this->app->register(GretelServiceProvider::class);
        // gretel shares the route's trail as the `breadcrumbs` prop. An error page has none (ErrorPage): its route's models may never have bound, so a typed
        // crumb closure would throw and turn a 404 into a 500.
        $this->app->booted(function (): void {
            $trail = class_exists(Inertia::class) ? Inertia::getShared('breadcrumbs') : null;
            if ($trail instanceof Closure) {
                Inertia::share('breadcrumbs', fn (Request $request): mixed => ErrorPage::is($request) ? [] : $this->app->call($trail, ['request' => $request]));
            }
        });
        $features = $this->features();
        if ($features === []) {
            return;
        }
        // The migrator lists the package's migrations less the app's copies (PackageMigrator); built only when a command resolves it. With no
        // feature listed, the app keeps its own.
        $this->app->extend('migrator', fn ($migrator, $app) => PackageMigrator::from($migrator, $app));
        foreach ($features as $id) {
            $this->app->register(self::FEATURES[$id][0]);
        }
        // A page's layout defaults to a heading and a document title; the shell feature replaces it with navigation and breadcrumbs.
        $this->app->bindIf(PageLayouts::class, PlainPageLayouts::class);
        // A Workbench's layout is remembered in the browser only, unless session-ui binds its per-person store.
        $this->app->bindIf(WorkbenchPreferences::class, NullWorkbenchPreferences::class);
        // The memos begin first in `web` (core's StartKitRequest), before any host middleware; the brand switch needs the session, so it runs late (session-ui's PrepareKitRequest).
        $this->app->singleton(Registry::class, fn (): Registry => self::registry($features)->webFooterUsing(Brand::webFooter(...))->beforeRequestUsing(BrandPreview::apply(...))->startRequestUsing(static function () use ($features): void {
            // Without access (a core and shell host signing in through session-ui) there is nothing of it to forget, and its classes stay unloaded.
            if (in_array('access', $features, true)) {
                app(Access\Permissions::class)->remember();
                app(Access\Capabilities::class)->remember();
                app(Access\Entitlements::class)->remember();
            }
            app(RequestMemo::class)->remember();
        }));
        // One per request: what the shell, the layout and the page all look up is read once (once(), on the scoped instance), and any write empties it.
        $this->app->scoped(RequestMemo::class);
        // Concierge's membership reads (the members index, the grant policy) go through it too, so a page reads the viewer's membership once. Only
        // Concierge's own class is swapped: a host's own Concierge binding is kept, and the kit's reads of it are still remembered (RequestMemo).
        if (! $this->app->resolved(Concierge::class)) {
            $this->app->extend(Concierge::class, fn (Concierge $concierge): Concierge => $concierge::class === Concierge::class ? new KitConcierge : $concierge);
        }
        // One per request too: the workspace column answers it has read (the shared cache holds each column's for a day).
        $this->app->scoped(WorkspaceColumns::class);
        // A job run in the request (the sync queue) reads afresh, and the request after it does not see what the job read.
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *', JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class], static function (): void {
            if (app()->resolved(RequestMemo::class)) {
                app(RequestMemo::class)->flush();
            }
        });
        // Any write or locking read on any connection, by any path (the query builder, a raw query, a package's pivot), and any rollback: a read after a
        // write or a lock is never answered from one before it, nor from rows a rollback undid. SQLite compiles no lock, so there the outermost
        // transaction beginning stands in for it (a savepoint inside one, a dashboard widget's, keeps the memo). It errs toward emptying, which costs a read.
        Event::listen(QueryExecuted::class, static function (QueryExecuted $query): void {
            if (app()->resolved(RequestMemo::class) && RequestMemo::writesOrLocks($query->sql)) {
                app(RequestMemo::class)->flush();
            }
        });
        Event::listen([TransactionBeginning::class, TransactionRolledBack::class], static function (TransactionBeginning|TransactionRolledBack $event): void {
            if (app()->resolved(RequestMemo::class) && ($event instanceof TransactionRolledBack || ($event->connection->getDriverName() === 'sqlite' && $event->connection->transactionLevel() === 1))) {
                app(RequestMemo::class)->flush();
            }
        });
    }

    /** The brand reaches mail: the sender is always the product's name, replies go to the hello address, and the mail views are the kit's branded ones. */
    private function bootBrand(bool $core): void
    {
        Brand::applyToMail();
        if ($core) {
            $this->bootMailStop();
        }
        // For core's deploy preflight: the host's published mail views that replace the kit's (a published footer or layout drops the kit's footer, and with it
        // the operator's lines and the stop link).
        $this->app->instance('kit.mail-view-overrides', function (): array {
            $kit = realpath(dirname(__DIR__, 2).'/resources/views/mail');
            $files = [];
            foreach ((array) config('mail.markdown.paths', []) as $path) {
                if (realpath((string) $path) === $kit || ! is_dir((string) $path)) {
                    continue;
                }
                foreach (['html/layout', 'html/message', 'html/footer', 'html/header', 'text/message', 'text/footer'] as $view) {
                    if (is_file($file = rtrim((string) $path, '/').'/'.$view.'.blade.php')) {
                        $files[] = $file;
                    }
                }
            }

            return $files;
        });
        // The brand's images in mail (the header's lockup, a host view's mark) are local PNGs sent inline (CID attachments), never remote or data images.
        Event::listen(MessageSending::class, [InlineBrandImages::class, 'handle']);
        // Appended: a host's published resources/views/vendor/mail keeps priority over the kit's branded views.
        FluentMailMessage::appendMailPath(dirname(__DIR__, 2).'/resources/views/mail');
    }

    /** Whether bootMailStop() has run: its listener, route, view path and command are registered once, however many ways they are asked for. */
    private bool $mailStopBooted = false;

    /**
     * "Stop these emails" (core migrates its table): the send-time swap of its link that skips a stopped guest or commercial send and adds List-Unsubscribe, the
     * signed stop route, its page's view namespace, and kit:mail:suppress. With branded mail (bootBrand()), or wherever the kit's mail views are loaded (a host
     * with brand_mail off that appends them with FluentMailMessage::appendMailPath()), since their footer links the stop. Once only.
     */
    private function bootMailStop(): void
    {
        if ($this->mailStopBooted) {
            return;
        }
        $this->mailStopBooted = true;
        Event::listen(MessageSending::class, [MailSuppressions::class, 'handle']);
        $this->app->make(Registry::class)->routes(dirname(__DIR__).'/Mail/routes/mail.php', null);
        // Its page is kit::mail-stop (mcp registers the same namespace for its own page; a second path to the same views is harmless).
        $this->loadViewsFrom(dirname(__DIR__, 2).'/resources/views', 'kit');
        // For a stop request that reached the support address.
        $this->commands([SuppressMailCommand::class]);
    }

    public function boot(): void
    {
        // Passport's keys arrive in whatever form a platform's dashboard allows (real newlines, escaped newlines, base64): the PEM it needs is made here, before it is read.
        if ($this->app->make('config')->has('passport')) {
            PassportKeys::apply($this->app->make('config'));
        }
        // How the keys arrived, for the preflight to report (the form only, never a key).
        $this->app->instance('kit.passport-key-forms', fn (): array => PassportKeys::forms());
        // Every cache the kit's packages build runs with `php artisan optimize` (and clears with `optimize:clear`): gretel registers the breadcrumbs, laravel-data and laravel-settings
        // theirs; the discovered structures (laravel-data's, medialibrary's and the kit's own) are cached here.
        // The hands-free deploy: the role and permission syncs follow a migrate (see CatalogSync), and /up runs the in-process production checks (HealthChecks).
        // Each belongs to the features that own what it touches, so a host that adopted fewer features boots none of the rest.
        $features = $this->features();
        // Branded mail: explicit true or false wins. Unset, session-ui turns it on only once the brand is filled in (no placeholders left), so a host with its own
        // branding is never sent half-branded mail. /up fails on unresolved placeholders only when the host OPTED IN (brand_mail true): a default never takes /up red.
        // Neither asks for the operator's keys: a missing legal name, address or support contact never falls back to unbranded mail; send time refuses it in
        // production (kit:preflight names it first), and an address saved in Settings › Platform mail, which only the database knows, counts.
        $brandMail = config('kit.brand_mail');
        $branded = $brandMail === true || ($brandMail === null && in_array('session-ui', $features, true) && Brand::placeholders(false) === []);
        $placeholderCheck = $brandMail === true;
        // The workspace column checks are cached across requests (WorkspaceColumns); any migration, up or down, may change them, so it forgets them (and the request's).
        // A braced closure, never an arrow function: a listener that returns false stops the event, so CatalogSync (below) would never run after a migrate.
        Event::listen(MigrationsEnded::class, function (): void {
            rescue(fn () => app(WorkspaceColumns::class)->forget(), report: false);
        });
        if (in_array('access', $features, true)) {
            Event::listen([MigrationsEnded::class, NoPendingMigrations::class], CatalogSync::class);
        }
        if ($features !== []) {
            // /up runs the in-process checks only; the database checks run in kit:preflight, and in /up too once the app opts in with kit.health.deep. With RLS on
            // (workspaces), they read as the runtime role and check its grants (Rls::ungranted), so a restore that left them out reports down.
            $rls = in_array('workspaces', $features, true);
            $health = static fn (): HealthChecks => new HealthChecks(
                $placeholderCheck ? static fn (): array => Brand::placeholders(false) : static fn (): array => [],
                $features,
                $rls ? static fn (): ?string => Rls::enabled() ? Rls::connection() : null : null,
                $rls ? static fn (string $connection): array => array_map(fn (object $row): string => $row->name, Rls::ungranted(DB::connection($connection))) : null,
                (bool) config('kit.health.deep', false),
            );
            Event::listen(DiagnosingHealth::class, fn (DiagnosingHealth $event) => $health()->handle($event));
            $this->app->instance('kit.database-problems', fn (): array => $health()->databaseFailures());
        }
        // For core's deploy preflight: what the platform mail's footer lacks, which refuses every kit mail in production. Judged when called: with the kit's branded
        // mail on, or with the kit's mail views on mail.markdown.paths anyway (a host that appended them itself, brand_mail off), since its footer then refuses too.
        $views = static fn (): bool => in_array(realpath(dirname(__DIR__, 2).'/resources/views/mail'), array_map(fn (mixed $path): string|false => realpath((string) $path), (array) config('mail.markdown.paths', [])), true);
        $this->app->instance('kit.mail-problems', fn (): array => $branded || $views() ? Brand::mailProblems(Brand::mailBrand()) : []);
        // And what fixes it. With brand_mail off nothing fills mail.brand (applyToMail() runs with branded mail only), so config/brand.php alone never reaches the footer.
        $this->app->instance('kit.mail-fix', fn (): string => $branded || ! $views() ? 'Set it in config/brand.php.' : 'The kit\'s mail views are loaded with kit.brand_mail off, so the footer reads an empty mail.brand: fill config/brand.php and set config([\'mail.brand\' => Brand::mail()]) in a provider\'s boot(), or turn kit.brand_mail on.');
        $this->commands([PreflightCommand::class, QueryReportCommand::class, FirstRunDemoCommand::class, CacheCommand::class, ClearCommand::class]);
        $this->optimizes('structure-scouts:cache', 'structure-scouts:clear', 'kit-structure-scouts');
        // Nothing to cache since 0.18 (the features are config); kept so a deploy's `optimize` and `optimize:clear` still find them.
        $this->optimizes('kit:cache', 'kit:clear', 'kit');
        // Published files are the app's own (host-owned): no feature generates or owns them.
        $this->publishes([dirname(__DIR__, 2).'/config/kit.php' => $this->app->configPath('kit.php')], 'kit-config');
        // The app's own brand file, every key commented out at the kit's default: uncomment a key to set it (it then wins over the kit default).
        $this->publishes([dirname(__DIR__, 2).'/resources/stubs/brand.php' => $this->app->configPath('brand.php')], 'kit-brand');
        // The self-hosted font files (kit.fonts_source = self): <x-kit::fonts /> points at public/vendor/kit/fonts.
        $this->publishes([dirname(__DIR__, 2).'/resources/fonts/files' => $this->app->publicPath(Fonts::PUBLISHED)], 'kit-fonts');
        // For core's deploy preflight: whether kit.fonts_source is self and the set's files are not published (pages would use the system fonts).
        $this->app->instance('kit.fonts-unpublished', fn (): bool => rescue(fn (): bool => Fonts::source() === 'self' && ! Fonts::published(Fonts::faces(Fonts::set(config('kit.fonts')))), false, false));
        $this->callAfterResolving(BladeCompiler::class, function (BladeCompiler $blade): void {
            $blade->component('kit::fonts', Fonts::class);
            $blade->component('kit::brand', BrandHead::class);
            // The no-JavaScript components (docs/blade.md): <x-kit::button>, <x-kit::input>, <x-kit::field> and <x-kit::form-card>, anonymous Blade views.
            $blade->anonymousComponentPath(dirname(__DIR__, 2).'/resources/views/components', 'kit');
        });
        if ($branded) {
            $this->bootBrand(in_array('core', $features, true));
        } elseif (in_array('core', $features, true)) {
            // Branded mail off, but a host may load the kit's mail views itself (appendMailPath(), in any provider's boot): judged once every provider has
            // booted, the same realpath test preflight uses, and before the kit's routes load (below), so the stop route is among them.
            $this->app->booted(function () use ($views): void {
                if ($views()) {
                    $this->bootMailStop();
                }
            });
        }
        // The domain models (kit.models): a configured class that is not a model with its contract, or a feature adopted in part, stops the boot in local
        // and testing and is logged elsewhere, where the kit falls back to nothing: each read through that model fails on its own.
        if ($features !== [] && ($problems = DomainModels::problems()) !== []) {
            if ($this->app->environment('local', 'testing')) {
                throw new RuntimeException(implode(' ', $problems));
            }
            $this->app->booted(fn () => $this->app->make('log')->error(implode(' ', $problems)));
        }
        // Module navigation's shape (Registry::checkModulePages()): a third level or a cycle throws, nesting and pages outside a prefix warn; a module page icon
        // SectionIcon does not draw throws, a settings section's warns (Registry::checkIcons()). In development only.
        if ($this->app->environment('local', 'testing')) {
            $this->app->booted(function (): void {
                app(Registry::class)->checkModulePages(fn (string $message) => $this->app->make('log')->warning($message));
                app(Registry::class)->checkIcons(fn (string $message) => $this->app->make('log')->warning($message));
            });
        }
        // Each feature's migrations: the app's own copies under database/migrations/kit/<feature> (what kit:add wrote) and the package's directory,
        // database/migrations/<feature>, whose files the migrator lists less those the app has a copy of. Registered only when the migrator is resolved, never on a request.
        if ($features === []) {
            return;
        }
        $this->callAfterResolving('migrator', function (PackageMigrator $migrator) use ($features): void {
            foreach ($features as $id) {
                $migrator->feature($id, $this->app->databasePath('migrations/kit/'.$id));
            }
        });
        if ($this->app->routesAreCached()) {
            return;
        }
        $this->app->booted(fn () => app(Registry::class)->loadRoutes());
    }
}
