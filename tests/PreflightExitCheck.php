<?php

// kit:preflight fails closed: a row-level security or database problem, a probe that throws, or any failed tey/standards check is a non-zero exit, and only a clean run exits 0.
// A synthetic stand-in for standards:preflight returns a chosen exit; no database, host or provider.

require $argv[1] ?? dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Config\Repository;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Command;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tey\Kit\Features\Core\Deploy\PreflightCommand;

function preflightCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo "PASS {$message}\n";
}

final class FakeStandardsPreflight extends Command
{
    public static int $exit = 0;

    /** @var array<string, mixed> */
    public static array $options = [];

    protected $signature = 'standards:preflight {--skip=} {--ci} {--strict}';

    public function handle(): int
    {
        self::$options = $this->options();

        return self::$exit;
    }
}

try {
    $base = sys_get_temp_dir().'/kit-preflight-exit-'.bin2hex(random_bytes(4));
    mkdir($base, 0777, true);
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    $app = new Application($base);
    $app->instance('config', new Repository(['kit' => []]));
    Facade::setFacadeApplication($app);
    $artisan = new Artisan($app, new Dispatcher($app), 'test');
    $artisan->setAutoExit(false);
    $artisan->add($standards = new FakeStandardsPreflight);
    $artisan->add($preflight = new PreflightCommand);
    $run = function (array $args = []) use ($preflight): array {
        $input = new ArrayInput($args);
        $input->setInteractive(false);
        $output = new BufferedOutput;
        $code = $preflight->run($input, $output);

        return [$code, $output->fetch()];
    };

    [$code] = $run();
    preflightCheck($code === 0, 'a clean run exits 0');
    preflightCheck((FakeStandardsPreflight::$options['strict'] ?? false) === false, 'standards:preflight runs without --strict by default, so a host-dependent advisory does not fail the deploy');
    $run(['--strict' => true]);
    preflightCheck((FakeStandardsPreflight::$options['strict'] ?? false) === true, 'kit:preflight --strict passes --strict on');

    FakeStandardsPreflight::$exit = 1;
    [$code] = $run();
    preflightCheck($code === 1, 'a failed standards check exits non-zero');
    FakeStandardsPreflight::$exit = 2;
    [$code] = $run();
    preflightCheck($code === 1, 'a standards usage error exits non-zero');
    FakeStandardsPreflight::$exit = 0;

    $app->instance('kit.rls-problems', fn (): array => ['the runtime role app is a superuser, which bypasses RLS']);
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Row-level security: the runtime role app is a superuser'), 'an RLS problem is printed and exits non-zero, though every standards check passed');

    $app->instance('kit.rls-problems', fn (): array => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'could not run'), 'an RLS probe that throws fails closed');

    $app->instance('kit.rls-problems', fn (): array => []);
    [$code] = $run();
    preflightCheck($code === 0, 'with no RLS problem the run is clean again');

    // The database checks /up leaves out by default (HealthChecks::databaseFailures()): a missing table or a revoked grant fails the deploy, a probe that
    // throws fails closed, and --ci (no production database) skips them.
    $app->instance('kit.database-problems', fn (): array => ['the table app_meta is missing']);
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Database: the table app_meta is missing.'), 'a missing table is printed and exits non-zero, though every standards check passed');
    [$code, $out] = $run(['--ci' => true]);
    preflightCheck($code === 0 && ! str_contains($out, 'Database:'), '--ci skips the database checks, which need the production database');
    [$code, $out] = $run(['--skip' => ['database', 'queue.config']]);
    preflightCheck($code === 0 && ! str_contains($out, 'Database:') && (FakeStandardsPreflight::$options['skip'] ?? null) === 'queue.config', '--skip=database skips them, and only the other skip names reach standards ('.json_encode(FakeStandardsPreflight::$options['skip'] ?? null).')');
    $run(['--skip' => ['database,queue.config']]);
    preflightCheck((FakeStandardsPreflight::$options['skip'] ?? null) === 'queue.config', 'a comma-separated --skip=database,queue.config is split the same way');
    $app->instance('kit.database-problems', fn (): array => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Database: the check could not run (RuntimeException).'), 'a database probe that throws fails closed');
    $app->instance('kit.database-problems', fn (): array => []);
    [$code] = $run();
    preflightCheck($code === 0, 'with every table present and readable the run is clean again');

    // The MCP server with no instructions of the app's own: an advisory naming what assistants read instead, never a failure; none once the app words its own.
    $app->instance('kit.mcp-default-instructions', fn (): ?string => 'Tools for Acme Rota, covering its schedule.');
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, 'kit.mcp.server.instructions is not set') && str_contains($out, 'Tools for Acme Rota, covering its schedule.'), 'unset MCP instructions are an advisory naming the default, and the run still exits 0');
    $app->instance('kit.mcp-default-instructions', fn (): ?string => null);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'kit.mcp.server.instructions'), 'an app with its own MCP instructions gets no advisory');

    // KIT_SOLE_OWNER or KIT_WORKSPACES_TAGS set while the app's published config/kit.php has a lifecycle or workspaces block without the key (mergeConfigFrom
    // is one level deep, so nothing reads the variable): an advisory naming the line to add, never a failure; none once the key is there, or the variable unset.
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'KIT_SOLE_OWNER') && ! str_contains($out, 'KIT_WORKSPACES_TAGS'), 'with neither variable set there is no advisory');
    foreach (['KIT_SOLE_OWNER' => 'delete', 'KIT_WORKSPACES_TAGS' => 'false'] as $env => $value) {
        putenv($env.'='.$value);
        $_ENV[$env] = $_SERVER[$env] = $value;
    }
    $app['config']->set('kit.lifecycle', ['account_delete' => true]);
    $app['config']->set('kit.workspaces', ['provisioning' => 'invite_only']);
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, "KIT_SOLE_OWNER is set but your config/kit.php has no kit.lifecycle.sole_owner") && str_contains($out, "Add 'sole_owner' => env('KIT_SOLE_OWNER', 'refuse') to its lifecycle block") && str_contains($out, "KIT_WORKSPACES_TAGS is set but your config/kit.php has no kit.workspaces.tags") && str_contains($out, "?? true to its workspaces block"), 'a variable the published config never reads is an advisory naming the line to add, and the run still exits 0');
    $app['config']->set('kit.lifecycle.sole_owner', 'delete');
    $app['config']->set('kit.workspaces.tags', false);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'KIT_SOLE_OWNER') && ! str_contains($out, 'KIT_WORKSPACES_TAGS'), 'with the keys in the published config there is no advisory');
    foreach (['KIT_SOLE_OWNER', 'KIT_WORKSPACES_TAGS'] as $env) {
        putenv($env);
        unset($_ENV[$env], $_SERVER[$env]);
    }
    $app['config']->set('kit.lifecycle', []);
    $app['config']->set('kit.workspaces', []);

    // The kit's error page missing from the app or its build (session-ui's probe): an advisory naming the scaffold command, never a failure, as errors keep their status.
    $app->instance('kit.error-page-missing', fn (): bool => true);
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, 'Workspace/Error/Page.vue) is missing') && str_contains($out, 'kit:scaffold session-ui --only=resources/js/pages/Workspace/Error/Page.vue'), 'a missing error page is an advisory naming the scaffold command, and the run still exits 0');
    $app->instance('kit.error-page-missing', fn (): bool => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'Workspace/Error'), 'an error page probe that throws stays quiet: it is advice, not a gate');
    $app->instance('kit.error-page-missing', fn (): bool => false);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'Workspace/Error'), 'an app with the page built gets no advisory');

    // Account deletion on, deleting a sole owner's workspace (sole_owner delete), with no workspace purge bound (session-ui's probe): an advisory naming the contract to bind, never a failure.
    $app->instance('kit.account-delete-workspace-purge-missing', fn (): bool => true);
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, 'kit.lifecycle.account_delete is on with sole_owner delete but no Tey\Kit\Features\Workspaces\Contracts\PurgesWorkspaceData is bound'), 'account deletion without a workspace purge is an advisory naming PurgesWorkspaceData, and the run still exits 0');
    $app->instance('kit.account-delete-workspace-purge-missing', fn (): bool => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'account_delete'), 'a workspace purge probe that throws stays quiet');
    $app->instance('kit.account-delete-workspace-purge-missing', fn (): bool => false);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'account_delete'), 'an app with the workspace purge bound gets no advisory');

    // The session check (session-ui's probe, run for real by test:route-groups): shadowed (a 404 or an HTML page at check_path) fails the deploy, naming
    // check_path; another answer is a warning; a probe that throws fails closed; a check that answers is quiet.
    $app->instance('kit.session-check', fn (): ?array => ['path' => '/session', 'answer' => 'an HTML page (200)', 'shadowed' => true]);
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Session check: GET /session answered with an HTML page (200), not the kit\'s session check: another route shadows it') && str_contains($out, 'Set kit.routes.session-ui.check_path to a path no other route answers'), 'a shadowed session check is printed, says to set check_path, and exits non-zero though every standards check passed');
    $app->instance('kit.session-check', fn (): ?array => ['path' => '/session', 'answer' => 'a 404', 'shadowed' => true]);
    [$code, $out] = $run(['--ci' => true]);
    preflightCheck($code === 1 && str_contains($out, 'GET /session answered with a 404'), 'a 404 there fails too, with --ci as well: it needs no production secret');
    $app->instance('kit.session-check', fn (): ?array => ['path' => '/session', 'answer' => 'a 500 that is not the session check\'s answer', 'shadowed' => false]);
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, 'answered with a 500') && str_contains($out, 'set kit.routes.session-ui.check_path'), 'any other answer is a warning naming check_path, and the run still exits 0');
    $app->instance('kit.session-check', fn (): ?array => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Session check: the check could not run (RuntimeException).'), 'a session check probe that throws fails closed');
    $app->instance('kit.session-check', fn (): ?array => null);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'Session check'), 'a session check that answers is quiet');

    // Fortify's two-factor setup routes without password.confirm (session-ui's probe, run for real by test:sign-in-defaults): production fails, naming each
    // route; elsewhere a warning; a probe that throws fails closed in production; none is quiet.
    $app->instance('kit.two-factor-unconfirmed', fn (): array => ['DELETE /user/two-factor-authentication', 'GET /user/two-factor-secret-key']);
    $app->instance('env', 'production');
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Two-factor: DELETE /user/two-factor-authentication, GET /user/two-factor-secret-key answers a signed-in session without asking for the password again. Add the `password.confirm` middleware to it.'), 'in production, a two-factor setup route without password.confirm is printed and exits non-zero though every standards check passed');
    $app->instance('kit.two-factor-unconfirmed', fn (): array => throw new RuntimeException('boom'));
    [$code, $out] = $run();
    preflightCheck($code === 1 && str_contains($out, 'Two-factor: the check for password confirmation on Fortify\'s two-factor routes could not run (RuntimeException).'), 'in production, a two-factor probe that throws fails closed');
    $app->instance('kit.two-factor-unconfirmed', fn (): array => []);
    [$code, $out] = $run();
    preflightCheck($code === 0 && ! str_contains($out, 'Two-factor'), 'in production, every two-factor setup route behind password.confirm is quiet');
    $app->instance('kit.two-factor-unconfirmed', fn (): array => ['DELETE /user/two-factor-authentication']);
    $app->instance('env', 'local');
    [$code, $out] = $run();
    preflightCheck($code === 0 && str_contains($out, 'Two-factor: DELETE /user/two-factor-authentication answers') && str_contains($out, 'Production fails on this.'), 'outside production it is a warning, and the run still exits 0');

    echo "Preflight exit checks passed.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
