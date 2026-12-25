<?php

// The shared production Telescope filter (docs/telescope.md): synthetic IncomingEntry objects through ProductionFilter on each branch, then through
// Telescope's own record and store on in-memory SQLite with the Telescope tables, counting every query. A guest's successful request must keep nothing,
// never call hasMonitoredTag() and run no query; a signed-in one must read telescope_monitoring (the control that shows the count can see it).
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Telescope\Contracts\EntriesRepository;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\IncomingExceptionEntry;
use Laravel\Telescope\Storage\DatabaseEntriesRepository;
use Laravel\Telescope\Telescope;
use Tey\Kit\KitServiceProvider;
use Tey\Kit\Telescope\ProductionFilter;

require $argv[1] ?? 'vendor/autoload.php';

function telescopeFilterCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

// Counts hasMonitoredTag() calls and still asks the real repository.
final class SpyEntry extends IncomingEntry
{
    public static int $monitoredTagCalls = 0;

    public function hasMonitoredTag()
    {
        self::$monitoredTagCalls++;

        return parent::hasMonitoredTag();
    }
}

try {
    // laravel/telescope is the app's dependency: only this class may name it, so a kit without Telescope still boots.
    $naming = array_filter(iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src', FilesystemIterator::SKIP_DOTS))), fn (SplFileInfo $file): bool => ! str_contains($file->getPathname(), '/src/Telescope/') && str_contains((string) file_get_contents($file->getPathname()), 'Laravel\\Telescope'));
    telescopeFilterCheck($naming === [], 'no kit source outside src/Telescope names Laravel\\Telescope'.($naming === [] ? '' : ': '.implode(', ', array_keys($naming))));
    $composer = json_decode((string) file_get_contents(dirname(__DIR__).'/composer.json'), true, 512, JSON_THROW_ON_ERROR);
    telescopeFilterCheck(! isset($composer['require']['laravel/telescope']) && isset($composer['suggest']['laravel/telescope']), 'composer.json suggests laravel/telescope and never requires it');

    $root = sys_get_temp_dir().'/kit-telescope-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([KitServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();
    config([
        'database.default' => 'telescope',
        'database.connections.telescope' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        'telescope.storage.database.connection' => 'telescope',
        'cache.default' => 'array',
        'cache.stores.array' => ['driver' => 'array'],
    ]);
    (require dirname(__DIR__).'/vendor/laravel/telescope/database/migrations/2018_08_08_100000_create_telescope_entries_table.php')->up();
    DB::table('telescope_monitoring')->insert(['tag' => 'watched']);
    $app->singleton(EntriesRepository::class, fn () => new DatabaseEntriesRepository('telescope'));

    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });
    $console = new ReflectionProperty(Application::class, 'isRunningInConsole');
    $as = function (string $env, bool $console_) use ($app, $console): void {
        $app['env'] = $env;
        $console->setValue($app, $console_);
    };
    $user = new GenericUser(['id' => 7, 'name' => 'Ada', 'email' => 'ada@example.test']);
    $entry = fn (string $type, array $content = [], array $tags = [], bool $signedIn = false): SpyEntry => tap(SpyEntry::make($content)->type($type)->tags($tags), fn ($e) => $signedIn ? $e->user($user) : null);
    $filter = new ProductionFilter;
    // [kept, hasMonitoredTag() calls, queries] for one entry.
    $run = function (IncomingEntry $e, ?ProductionFilter $f = null) use ($app, $filter, &$queries): array {
        // A fresh repository each time, so monitored tags are read again rather than remembered from the last entry.
        $app->forgetInstance(EntriesRepository::class);
        SpyEntry::$monitoredTagCalls = 0;
        $queries = 0;
        $kept = ($f ?? $filter)($e);

        return [$kept, SpyEntry::$monitoredTagCalls, $queries];
    };

    $request = ['method' => 'GET', 'uri' => '/', 'response_status' => 200];
    $reportable = fn (bool $signedIn = false) => tap(new IncomingExceptionEntry(new RuntimeException('boom'), ['class' => RuntimeException::class, 'file' => __FILE__, 'line' => 1]), fn ($e) => $e->type(EntryType::EXCEPTION) && $signedIn && $e->user($user));
    $notReportable = new IncomingExceptionEntry(ValidationException::withMessages(['x' => 'y']), ['class' => ValidationException::class, 'file' => __FILE__, 'line' => 1]);
    $notReportable->type(EntryType::EXCEPTION);

    // Production, a guest's web request.
    $as('production', false);
    telescopeFilterCheck($run($reportable())[0] === true, 'production guest: a reportable exception is kept');
    telescopeFilterCheck($run($entry(EntryType::REQUEST, ['response_status' => 500] + $request))[0] === true && $run($entry(EntryType::REQUEST, ['response_status' => 503] + $request))[0] === true, 'production guest: a failed request (500, 503) is kept');
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true]))[0] === true, 'production guest: a slow query is kept');
    foreach (['warning', 'error', 'critical', 'alert', 'emergency'] as $level) {
        telescopeFilterCheck($run($entry(EntryType::LOG, ['level' => $level, 'message' => 'x']))[0] === true, "production guest: a {$level} log is kept");
    }
    $guestDropped = [
        'a successful request (200)' => $entry(EntryType::REQUEST, $request),
        'a 499 request (the boundary below failed)' => $entry(EntryType::REQUEST, ['response_status' => 499] + $request),
        'a fast query' => $entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false]),
        'a notice log' => $entry(EntryType::LOG, ['level' => 'notice', 'message' => 'x']),
        'an info log' => $entry(EntryType::LOG, ['level' => 'info', 'message' => 'x']),
        'a non-reportable exception (validation)' => $notReportable,
        'a request with a monitored tag' => $entry(EntryType::REQUEST, $request, ['watched']),
        'a mail' => $entry(EntryType::MAIL, [], ['watched']),
        'a view' => $entry(EntryType::VIEW),
    ];
    foreach ($guestDropped as $label => $e) {
        [$kept, $calls, $count] = $run($e);
        telescopeFilterCheck($kept === false && $calls === 0 && $count === 0, "production guest: {$label} is dropped, without hasMonitoredTag() and with no query (kept ".var_export($kept, true).", {$calls} calls, {$count} queries)");
    }

    // Production, a signed-in web request.
    telescopeFilterCheck($run($reportable(true))[0] === true && $run($entry(EntryType::REQUEST, ['response_status' => 500] + $request, signedIn: true))[0] === true, 'production signed-in: a reportable exception and a failed request are kept');
    foreach (ProductionFilter::SIGNED_IN_TYPES as $type) {
        [$kept, $calls] = $run($entry($type, $type === EntryType::REQUEST ? $request : [], signedIn: true));
        telescopeFilterCheck($kept === true && $calls === 0, "production signed-in: a {$type} entry (a default type) is kept without a monitored-tag lookup");
    }
    [$kept, $calls, $count] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['watched'], signedIn: true));
    telescopeFilterCheck($kept === true && $calls === 1 && $count === 1, "production signed-in: a fast query with a monitored tag is kept, after one telescope_monitoring read ({$calls} calls, {$count} queries)");
    [$kept, $calls, $count] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['other'], signedIn: true));
    telescopeFilterCheck($kept === false && $calls === 1 && $count === 1, 'production signed-in: a fast query with an unmonitored tag is dropped');
    telescopeFilterCheck($run($entry(EntryType::VIEW, [], [], signedIn: true))[0] === false, 'production signed-in: a view (not a default type, no tags) is dropped');
    $narrow = new ProductionFilter([EntryType::QUERY]);
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], signedIn: true), $narrow)[0] === true && $run($entry(EntryType::REQUEST, $request, signedIn: true), $narrow)[0] === false, 'production signed-in: the configured types replace the defaults (query kept, request dropped)');
    telescopeFilterCheck($run($entry(EntryType::REQUEST, $request), $narrow)[0] === false, 'production guest: the configured types never reach a guest');

    // Production, background work (console, queue, schedule): no user, kept as a signed-in request is.
    $as('production', true);
    telescopeFilterCheck($run($entry(EntryType::JOB, ['status' => 'processed']))[0] === true && $run($entry(EntryType::SCHEDULED_TASK))[0] === true && $run($entry(EntryType::JOB, ['status' => 'failed']))[0] === true, 'production console: jobs (processed and failed) and scheduled tasks are kept with no user');
    [$kept, $calls] = $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false], ['watched']));
    telescopeFilterCheck($kept === true && $calls === 1, 'production console: a query with a monitored tag is kept: the guest rule never applies to background work');
    telescopeFilterCheck($run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false]))[0] === false && $run($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true]))[0] === true && $run($entry(EntryType::LOG, ['level' => 'error']))[0] === true, 'production console: a fast query without tags is dropped; a slow query and an error log are kept');

    // telescope.log_everything, and every other environment.
    $as('production', false);
    config(['telescope.log_everything' => true]);
    foreach ($guestDropped as $label => $e) {
        telescopeFilterCheck($run($e)[0] === true, "production guest with telescope.log_everything: {$label} is kept");
    }
    config(['telescope.log_everything' => false]);
    foreach (['local', 'staging', 'testing'] as $env) {
        $as($env, false);
        telescopeFilterCheck(array_filter($guestDropped, fn ($e) => $run($e)[0] !== true) === [], "{$env} guest: every entry is kept");
    }

    // Through Telescope itself: register(), record and store, as a request's terminate would.
    $as('production', false);
    Telescope::$filterUsing = [];
    ProductionFilter::register();
    telescopeFilterCheck(count(Telescope::$filterUsing) === 1, 'register() adds one filter to Telescope');
    Telescope::startRecording(false);
    $store = function () use ($app, &$queries): int {
        $queries = 0;
        Telescope::store($app->make(EntriesRepository::class));

        return $queries;
    };
    SpyEntry::$monitoredTagCalls = 0;
    $queries = 0;
    Telescope::recordQuery($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => false, 'time' => 1.0], ['watched']));
    Telescope::recordLog($entry(EntryType::LOG, ['level' => 'info', 'message' => 'hello']));
    Telescope::recordView($entry(EntryType::VIEW, ['name' => 'welcome']));
    Telescope::recordRequest($entry(EntryType::REQUEST, $request, ['watched']));
    $recorded = $queries;
    $stored = $store();
    $calls = SpyEntry::$monitoredTagCalls;
    telescopeFilterCheck($recorded === 0 && $stored === 0 && $calls === 0 && DB::table('telescope_entries')->count() === 0, "a guest's successful request through Telescope: nothing stored, no hasMonitoredTag(), zero queries ({$recorded} while recording, {$stored} storing)");
    Telescope::recordRequest($entry(EntryType::REQUEST, ['response_status' => 500] + $request));
    Telescope::recordQuery($entry(EntryType::QUERY, ['sql' => 'select 1', 'slow' => true, 'time' => 900.0]));
    $store();
    telescopeFilterCheck(DB::table('telescope_entries')->orderBy('sequence')->pluck('type')->all() === ['request', 'query'], "a guest's failed request through Telescope: the request and the slow query are stored");
    DB::table('telescope_entries')->delete();
    Telescope::recordRequest($entry(EntryType::REQUEST, $request, signedIn: true));
    Telescope::recordView($entry(EntryType::VIEW, ['name' => 'welcome'], ['watched'], signedIn: true));
    $store();
    telescopeFilterCheck(DB::table('telescope_entries')->orderBy('sequence')->pluck('type')->all() === ['request', 'view'], 'a signed-in request through Telescope: the request and the view with a monitored tag are stored');
    Telescope::stopRecording();
    Telescope::$filterUsing = [];

    echo "Telescope production filter checks on synthetic entries and Telescope's database storage (SQLite); not covered: an app's own TelescopeServiceProvider and a real HTTP request.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
}
