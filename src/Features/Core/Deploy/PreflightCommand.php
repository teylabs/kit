<?php

namespace Tey\Kit\Features\Core\Deploy;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use Tey\Kit\Features\Core\UploadLimit;

/**
 * The deploy preflight under the kit's name: tey/standards' full checks (the mail transport's package, the cache, session and queue tables, the keys, the extensions) with a non-zero exit on a
 * misconfigured production, plus the kit's own tables and grants (HealthChecks::databaseFailures()) and which form the Passport keys arrived in. `--env-file=` rehearses a deploy against the values you would set in production: it runs the same checks in a
 * child process that reads that file instead of `.env`, and prints no value from it.
 */
final class PreflightCommand extends Command
{
    /** What a child needs to run PHP at all; everything else comes from the environment file. */
    private const SHELL = ['PATH', 'HOME', 'USER', 'TMPDIR', 'TMP', 'TEMP', 'LANG', 'LC_ALL', 'LC_CTYPE', 'TZ', 'PHPRC', 'PHP_INI_SCAN_DIR', 'SHELL', 'TERM'];

    /** Env variable => [kit key, the line an app's published config/kit.php adds for it], for keys added after apps published their config. */
    private const UNREAD_KEYS = [
        'KIT_SOLE_OWNER' => ['lifecycle.sole_owner', "'sole_owner' => env('KIT_SOLE_OWNER', 'refuse')"],
        'KIT_WORKSPACES_TAGS' => ['workspaces.tags', "'tags' => filter_var(env('KIT_WORKSPACES_TAGS', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true"],
    ];

    protected $signature = 'kit:preflight {--skip=* : Check names to skip (database: the kit table and grant checks)} {--ci : Skip the checks that need production secrets} {--strict : Fail on any failed standards check, advisories included (off by default: some advisories depend on the host, e.g. a managed queue, and pass locally)} {--env-file= : Rehearse against this environment file instead of .env (production values pulled to a local file; nothing in it is printed)}';

    protected $description = 'Run the full deployment preflight and exit non-zero on a misconfigured production (optional; migrate and optimize are the whole deploy)';

    public function handle(): int
    {
        if ($this->option('env-file') !== null) {
            return $this->rehearse((string) $this->option('env-file'));
        }
        // Row-level security (workspaces, opt-in, PostgreSQL only) fails closed: a runtime role that bypasses or owns, or an unprotected workspace table, fails the deploy.
        try {
            $rls = $this->laravel->bound('kit.rls-problems') ? ($this->laravel->make('kit.rls-problems'))() : [];
        } catch (\Throwable $error) {
            $rls = ['the check could not run ('.get_class($error).')'];
        }
        foreach ($rls as $problem) {
            $this->error('Row-level security: '.$problem.'.');
        }
        // `--skip=database` is the kit's own name: standards refuses a skip name it doesn't know, so it is taken out before the rest go there.
        $skips = array_values(array_filter(array_map('trim', explode(',', implode(',', (array) $this->option('skip')))), fn (string $name): bool => $name !== ''));
        $skipDatabase = in_array('database', $skips, true);
        $skips = array_values(array_diff($skips, ['database']));
        // The tables the adopted features need, readable on the connection requests use (and under RLS the runtime role's grants): the checks /up leaves out
        // unless kit.health.deep is on. They need the migrated production database, so run the preflight after `migrate --force`; --ci, --skip=database and a
        // rehearsal (--env-file) skip them.
        $database = [];
        if (! $this->option('ci') && ! $skipDatabase && $this->laravel->bound('kit.database-problems')) {
            try {
                $database = ($this->laravel->make('kit.database-problems'))();
            } catch (\Throwable $error) {
                $database = ['the check could not run ('.get_class($error).')'];
            }
        }
        foreach ($database as $problem) {
            $this->error('Database: '.$problem.'.');
        }
        // The platform mail's footer without the legal name, postal address or support contact (or with a credit that leaves out the legal name): in production
        // every kit mail is refused at send time, so the deploy fails here first (CASL, CAN-SPAM). Set them in config/brand.php, or 'private' => true for an internal-only app.
        try {
            $mail = $this->laravel->bound('kit.mail-problems') && $this->laravel->isProduction() ? ($this->laravel->make('kit.mail-problems'))() : [];
        } catch (\Throwable $error) {
            $mail = ['the check could not run ('.get_class($error).')'];
        }
        $fix = $this->laravel->bound('kit.mail-fix') ? rescue(fn (): string => ($this->laravel->make('kit.mail-fix'))(), 'Set it in config/brand.php.', false) : 'Set it in config/brand.php.';
        foreach ($mail as $problem) {
            $this->error('Mail footer: '.$problem.'. '.$fix);
        }
        // The session check a kit form asks after a 419 (session-ui's probe: GET check_path through the app). A 404 or an HTML page there means another route
        // shadows it, so a refused save is never retried: the deploy fails, as does a probe that throws. Any other answer (a 500 from a database this run
        // can't reach) can't be judged here: a warning.
        try {
            $session = $this->laravel->bound('kit.session-check') ? ($this->laravel->make('kit.session-check'))() : null;
        } catch (\Throwable $error) {
            $session = ['path' => null, 'answer' => 'the check could not run ('.get_class($error).')', 'shadowed' => true];
        }
        $sessionFix = 'Set kit.routes.session-ui.check_path to a path no other route answers, such as "/auth/session".';
        if ($session !== null && $session['path'] === null) {
            $this->error('Session check: '.$session['answer'].'.');
        } elseif ($session !== null) {
            $said = 'Session check: GET '.$session['path'].' answered with '.$session['answer'].', not the kit\'s session check';
            if ($session['shadowed']) {
                $this->error($said.': another route shadows it, so a kit form\'s save refused as expired (419) is never retried. '.$sessionFix);
            } else {
                $this->warn($said.', so this run can\'t tell whether a kit form reaches it. If another route answers it, '.lcfirst($sessionFix));
            }
        }
        $sessionFailed = $session !== null && $session['shadowed'];
        // Fortify's two-factor setup routes without a fresh password (session-ui's probe): a stolen session could turn two-factor off, or read and replace the
        // secret and recovery codes, on sign-in alone. SignInDefaults asks for it on Fortify's own routes, so this is an app's own copy. Fails in production
        // (a probe that throws too), a warning elsewhere.
        try {
            $twoFactor = $this->laravel->bound('kit.two-factor-unconfirmed') ? ($this->laravel->make('kit.two-factor-unconfirmed'))() : [];
            $said = 'Two-factor: '.implode(', ', $twoFactor).' answers a signed-in session without asking for the password again. Add the `password.confirm` middleware to it.';
        } catch (\Throwable $error) {
            $twoFactor = [$said = 'Two-factor: the check for password confirmation on Fortify\'s two-factor routes could not run ('.get_class($error).').'];
        }
        $twoFactorFailed = $twoFactor !== [] && $this->laravel->isProduction();
        if ($twoFactor !== []) {
            $twoFactorFailed ? $this->error($said) : $this->warn($said.' Production fails on this.');
        }
        // What upgrading to the operator-agnostic mail footer can leave behind, as warnings in every environment: outside production, what production would refuse (so a
        // rehearsal says so before the deploy); a Platform mail row saved by an earlier release; and published vendor mail views that replace the kit's footer.
        $mailWarnings = [];
        if ($this->laravel->bound('kit.mail-problems') && ! $this->laravel->isProduction()) {
            foreach (rescue(fn (): array => ($this->laravel->make('kit.mail-problems'))(), [], false) as $problem) {
                $mailWarnings[] = 'In production every kit mail but a reset or an address check would be refused: its footer has '.$problem.'. '.$fix;
            }
        }
        if ($this->laravel->bound('kit.platform-mail-warnings')) {
            array_push($mailWarnings, ...rescue(fn (): array => ($this->laravel->make('kit.platform-mail-warnings'))(), [], false));
        }
        foreach ($this->laravel->bound('kit.mail-view-overrides') ? rescue(fn (): array => ($this->laravel->make('kit.mail-view-overrides'))(), [], false) : [] as $file) {
            $mailWarnings[] = 'A published mail view replaces the kit\'s: '.$file.'. It drops the kit\'s footer (the operator\'s lines and the stop link); delete it, or copy the kit\'s footer into it (docs/mail.md).';
        }
        foreach ($mailWarnings as $warning) {
            $this->warn('Mail footer: '.$warning);
        }
        if (! array_key_exists('standards:preflight', $this->getApplication()?->all() ?? [])) {
            $this->error('tey/standards is not installed, so there is no preflight to run.');

            return self::FAILURE;
        }
        // standards takes its skips as one comma-separated string. `--strict` is opt-in: by default only blocking checks fail the deploy, because some advisories depend on the host (queue.failed-store on a managed queue) and cannot be seen before deploy.
        $exit = $this->call('standards:preflight', array_filter(['--skip' => implode(',', $skips), '--ci' => $this->option('ci'), '--strict' => (bool) $this->option('strict')]));
        // How the Passport keys arrived (never the keys): real newlines, escaped newlines or base64, all of which the kit turns into the PEM Passport needs at boot.
        // A kit upload cap the stack would cut down: PHP or medialibrary refuses the file first, so the page's hint would promise more than is accepted (the kit's
        // validation and hints already use the lower limit; this says which setting to raise). A warning: it refuses uploads, it doesn't break the deploy.
        $shortfalls = self::uploadShortfalls();
        if ($shortfalls !== []) {
            $this->newLine();
            $this->warn('Upload limits lower than the kit\'s caps (uploads are capped at the lower one):');
            foreach ($shortfalls as $shortfall) {
                $this->line('  '.$shortfall);
            }
        }
        // Self-hosted fonts that were never published: pages fall back to the system fonts (never the CDN). A warning, as it changes the look, not the app.
        if ($this->laravel->bound('kit.fonts-unpublished') && ($this->laravel->make('kit.fonts-unpublished'))() === true) {
            $this->newLine();
            $this->warn('kit.fonts_source is self but the font files are not published: pages use the system fonts. Deploy `php artisan vendor:publish --tag=kit-fonts --force`, or commit public/vendor/kit/fonts.');
        }
        // The kit's error page (session-ui's) missing from the app or its build: errors are Laravel's plain pages, at their real status, until it is scaffolded. A warning, as
        // it changes the look, not the app.
        if ($this->laravel->bound('kit.error-page-missing') && rescue(fn (): bool => ($this->laravel->make('kit.error-page-missing'))(), false, false) === true) {
            $this->newLine();
            $this->warn('The kit\'s error page (resources/js/pages/Workspace/Error/Page.vue) is missing from the app or its Vite build, so errors render as Laravel\'s plain pages. Run `php artisan kit:scaffold session-ui --only=resources/js/pages/Workspace/Error/Page.vue` and rebuild, or register your own renderer with Registry::errorPages().');
        }
        // Account deletion on, deleting a sole owner's workspace with the account (kit.lifecycle.sole_owner delete), with no PurgesWorkspaceData bound (session-ui's
        // probe): a person who owns a workspace alone is refused, and every new person owns one. A warning: those people can't delete their account, nothing else breaks.
        if ($this->laravel->bound('kit.account-delete-workspace-purge-missing') && rescue(fn (): bool => ($this->laravel->make('kit.account-delete-workspace-purge-missing'))(), false, false) === true) {
            $this->newLine();
            $this->warn('kit.lifecycle.account_delete is on with sole_owner delete but no Tey\\Kit\\Features\\Workspaces\\Contracts\\PurgesWorkspaceData is bound, so a person who is the only member of a workspace they own (every new person) is refused account deletion. Bind the purge handler for your workspace data, one that does nothing, explicitly, if you have none; kit.lifecycle.workspace_delete can stay off (docs/lifecycle-events.md).');
        }
        // An env variable for a key the app's published config/kit.php leaves out of a block it has: mergeConfigFrom is one level deep, so nothing reads the
        // variable and the kit's default applies. A warning, as the default is the safe one.
        foreach (self::UNREAD_KEYS as $env => [$key, $line]) {
            if (env($env) !== null && ! $this->laravel['config']->has('kit.'.$key)) {
                $this->newLine();
                $this->warn($env.' is set but your config/kit.php has no kit.'.$key.', so it is never read and the kit\'s default applies. Add '.$line.' to its '.explode('.', $key)[0].' block.');
            }
        }
        // The MCP server with no instructions of the app's own: assistants get the kit's, written from the app's name and its tools' areas. Advice, never a failure.
        $instructions = $this->laravel->bound('kit.mcp-default-instructions') ? rescue(fn (): ?string => ($this->laravel->make('kit.mcp-default-instructions'))(), null, false) : null;
        if (is_string($instructions)) {
            $this->newLine();
            $this->warn('kit.mcp.server.instructions is not set, so assistants read the kit\'s: "'.$instructions.'" Word your own in config/kit.php so an agent knows what the app is for and when to pick it (docs/mcp-tools.md).');
        }
        $forms = array_filter($this->laravel->bound('kit.passport-key-forms') ? ($this->laravel->make('kit.passport-key-forms'))() : [], fn (string $form): bool => $form !== 'missing');
        if ($forms !== []) {
            $this->newLine();
            $this->line('Passport keys: '.implode(', ', array_map(fn (string $env, string $form): string => $env.' as '.$form, array_keys($forms), $forms)));
        }

        // Fail closed: any problem (RLS, the database, the mail footer, the session check or two-factor here, or a failed check in standards) is a non-zero exit, whatever standards returned.
        return $rls === [] && $database === [] && $mail === [] && ! $sessionFailed && ! $twoFactorFailed && $exit === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The configured kit upload caps (avatar, and notes attachments when notes is configured) that PHP or medialibrary would cut down, one line each naming the
     * setting and both values. cap() is unchanged: this only reports.
     *
     * @return list<string>
     */
    public static function uploadShortfalls(): array
    {
        return UploadLimit::shortfalls(array_filter([
            'avatar' => (int) config('kit.avatar.max_kb', 2048) * 1024,
            'notes attachments' => config('kit.notes') === null ? null : (int) (config('kit.notes.media.max_kb') ?? 10240) * 1024,
        ]));
    }

    /** Runs the checks in a child that reads the given file as its whole environment, so the local `.env` cannot fill in what the production values leave out. */
    private function rehearse(string $path): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('There is no readable environment file at that path.');

            return self::FAILURE;
        }
        $contents = (string) file_get_contents($path);
        $name = 'kit-rehearsal-'.bin2hex(random_bytes(4));
        $copy = $this->laravel->basePath('.env.'.$name);
        file_put_contents($copy, $contents);
        chmod($copy, 0600);
        // What must never reach the output: the values whose names say they are secrets (a key, a password, a token, a URL that carries credentials), and each line of a multi-line one.
        $secrets = [];
        foreach (Dotenv::parse($contents) as $name => $value) {
            if (is_string($value) && strlen($value) >= 8 && preg_match('/KEY|SECRET|PASS|TOKEN|PRIVATE|DSN|URL/i', (string) $name) === 1) {
                $secrets[] = $value;
                foreach (preg_split('/\R/', $value) ?: [] as $line) {
                    if (strlen(trim($line)) >= 8 && ! str_starts_with(trim($line), '-----')) {
                        $secrets[] = trim($line);
                    }
                }
            }
        }
        usort($secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        try {
            // A rehearsal reads production values on this machine, without the migrated production database: the database checks are skipped.
            $command = [PHP_BINARY, $this->laravel->basePath('artisan'), 'kit:preflight', '--env='.$name, '--no-interaction', '--skip=database'];
            foreach ((array) $this->option('skip') as $skip) {
                $command[] = '--skip='.$skip;
            }
            if ($this->option('ci')) {
                $command[] = '--ci';
            }
            // The file is the whole environment: the local `.env` is not read, and neither is anything the shell happens to have set (a CACHE_STORE exported in your terminal must not
            // pass a rehearsal the platform would fail). The child gets what it needs to run PHP and the file's values, and nothing else.
            $file = array_map('strval', Dotenv::parse($contents));
            $env = [];
            foreach (array_keys(getenv()) as $inherited) {
                if (! in_array($inherited, self::SHELL, true)) {
                    $env[$inherited] = false;
                }
            }
            $masked = array_values(array_filter(array_keys($file), fn (string $name): bool => getenv($name) !== false && getenv($name) !== $file[$name]));
            if ($masked !== []) {
                $this->warn('Your shell sets '.implode(', ', $masked).' to a different value than the file. The file\'s is used for this rehearsal; a real deploy gets the platform\'s.');
            }
            $process = new Process($command, $this->laravel->basePath(), [...$env, ...$file], timeout: 120);
            $process->run();
            // Nothing from the file is printed: a value that somehow reached the output is replaced.
            $output = $process->getOutput().$process->getErrorOutput();
            foreach ($secrets as $value) {
                $output = str_replace($value, '***', $output);
            }
            $this->output->write($output);

            return $process->getExitCode() ?? self::FAILURE;
        } finally {
            @unlink($copy);
        }
    }
}
