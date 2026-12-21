<?php

namespace Tey\Kit\Features\Core\Deploy;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * What `/up` checks, on Laravel's DiagnosingHealth: the cheap things that make a deploy unusable when wrong. The key, the tables the kit needs (and `sessions` with the database session
 * driver), present and readable on the connection requests use (with RLS on, the runtime role, whose grants on the schema are checked too), and, in production, debug off and no
 * unresolved brand placeholders. A failure throws, which makes `/up` a 500. It is monitoring: nothing here blocks a deploy (that is `kit:preflight`). A pass is remembered for half a minute, so a probe every few seconds costs one set of checks.
 */
final class HealthChecks
{
    /**
     * @param  Closure(): list<string>  $placeholders  the brand keys still at a placeholder (from the composition root, which knows the brand)
     * @param  list<string>  $features  the adopted features; a table is required only when the feature that migrates it is adopted
     * @param  null|Closure(): ?string  $runtime  with RLS on, the runtime connection requests use; null (or no closure) reads the default connection
     * @param  null|Closure(string): list<string>  $ungranted  the tables and sequences that connection's login lacks its grants on (both from the composition root, which knows RLS)
     */
    public function __construct(private readonly Closure $placeholders, private readonly array $features = ['core', 'workspaces', 'access'], private readonly ?Closure $runtime = null, private readonly ?Closure $ungranted = null) {}

    public function handle(object $event): void
    {
        $key = 'kit.health.'.app()->environment().'.'.hash('crc32b', (string) config('app.key').config('session.driver').json_encode(($this->placeholders)()));
        try {
            if (Cache::get($key) === true) {
                return;
            }
        } catch (Throwable) {
            // no cache to remember with: check every time
        }
        $failures = $this->failures();
        if ($failures !== []) {
            throw new RuntimeException('Unhealthy: '.implode('; ', $failures));
        }
        try {
            Cache::put($key, true, 30);
        } catch (Throwable) {
        }
    }

    /** @return list<string> */
    public function failures(): array
    {
        $failures = [];
        if ((string) config('app.key') === '') {
            $failures[] = 'APP_KEY is not set';
        }
        $tables = ['users'];
        foreach (['workspaces' => ['workspaces', 'workspace_memberships'], 'access' => ['roles'], 'core' => ['app_meta'], 'session-ui' => ['signed_in_devices']] as $feature => $owned) {
            if (in_array($feature, $this->features, true)) {
                array_push($tables, ...$owned);
            }
        }
        if (config('session.driver') === 'database') {
            $tables[] = (string) config('session.table', 'sessions');
        }
        // Read as the app's requests read: the RLS runtime connection when RLS is on, else the default. hasTable() asks the catalogue, which needs no grant, so
        // each table is also read; and under RLS the runtime role's grants are checked across the schema, so a restore that left them out reports down.
        $rls = $this->runtime ? ($this->runtime)() : null;
        $name = $rls ?? (string) config('database.default');
        $db = DB::connection($name);
        foreach ($tables as $table) {
            if (! $db->getSchemaBuilder()->hasTable($table)) {
                $failures[] = 'the table '.$table.' is missing';
            } else {
                try {
                    $db->table($table)->limit(1)->exists();
                } catch (Throwable $error) {
                    $failures[] = 'the table '.$table.' cannot be read on the connection '.$name.' (SQLSTATE '.$error->getCode().')';
                }
            }
        }
        if ($rls !== null && $this->ungranted && ($names = ($this->ungranted)($rls)) !== []) {
            $failures[] = 'the runtime role lacks grants on '.count($names).' tables and sequences: '.implode(', ', array_slice($names, 0, 5)).(count($names) > 5 ? ', …' : '');
        }
        if (app()->isProduction()) {
            if (config('app.debug')) {
                $failures[] = 'APP_DEBUG is on in production';
            }
            if (($placeholders = ($this->placeholders)()) !== []) {
                $failures[] = 'brand placeholders are unresolved ('.implode(', ', $placeholders).')';
            }
        }

        return $failures;
    }
}
