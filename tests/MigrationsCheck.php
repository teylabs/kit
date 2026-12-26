<?php

// The kit's migrations load from the package (database/migrations/<feature>) since 0.18, deferring to an app's own copies under
// database/migrations/kit/<feature>: the package baselines are the stubs kit:add copied, byte for byte and by name; an app that ran its copies runs none
// of them again (a stamped copy too), and an edited copy is the one that runs. The 0.18 renames move the infrastructure tables' rows intact, run on a
// fresh database too, and refuse when both names exist. The adopt flags from config keep the kit from creating a host's table. Synthetic apps in temp directories, synthetic rows; no network. SQLite files by default;
// DB_CONNECTION=pgsql runs each app in its own kit_migrations_* schema of the PostgreSQL the DB_* variables name, dropped and recreated: point it only
// at a throwaway database.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Schema;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\PackageMigrator;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

// Kit tables with a workspace_id that docs/rls.md lists as not yet verified under RLS, by their names after migrate (the package renames applied). Frozen: a new workspace table is protected in its migration.
const UNVERIFIED_RLS = [
    'audit_events', 'workspace_entitlements', 'complimentary_grants', 'user_state', 'kit_finalize_confirmations', 'kit_finalizations', 'mcp_connections', 'kit_notes',
    'kit_note_intents', 'mcp_runs', 'kit_deliveries', 'kit_delivery_recipients', 'kit_delivery_events', 'workspace_mail_identities', 'settings_intents',
    'capability_overrides', 'plan_entitlements',
];
// Domain tables still created as kit_* (each feature's adopt migration renames them to the app's names). Frozen: a new table is never named kit_*.
const KIT_DOMAIN = [
    'kit_finalize_confirmations', 'kit_finalizations', 'kit_notes', 'kit_note_intents', 'kit_deliveries', 'kit_delivery_recipients', 'kit_delivery_events',
    'kit_security_events', 'kit_capability_overrides', 'kit_entitlements', 'kit_permission_defaults', 'kit_account_deletions', 'kit_user_state',
];
const PACKAGE = __DIR__.'/../database/migrations';
const FEATURES = ['core', 'workspaces', 'access', 'shell', 'session-ui', 'mcp'];
const RENAMES = [
    'kit_user_state' => 'user_state', 'kit_account_deletions' => 'account_deletions', 'kit_entitlements' => 'plan_entitlements', 'kit_permission_defaults' => 'permission_defaults',
    'kit_capability_overrides' => 'capability_overrides', 'kit_mcp_intents' => 'mcp_intents', 'kit_mcp_registrations' => 'mcp_registrations', 'kit_mcp_runs' => 'mcp_runs',
    // 0.51: generic nouns take a prefix.
    'entitlements' => 'workspace_entitlements', 'connections' => 'mcp_connections',
];
// 0.51's renames, one per feature, after the 0.18 ones.
const RENAMES_051 = ['2026_11_27_000305_rename_entitlements_table', '2026_11_27_000606_rename_connections_table'];
// 0.76: mcp_connection_workspaces, one row per workspace a connection covers, backfilled from each connection. 0.77's all_workspaces and 0.82's timestamps after it.
const CONNECTION_WORKSPACES = ['2026_12_03_000607_create_mcp_connection_workspaces_table', '2026_12_03_000608_add_all_workspaces_to_mcp_connections', '2026_12_03_000609_add_timestamps_to_mcp_connections'];
// 0.23: session-ui's signed_in_devices, an infrastructure table created by the package alone (no app ever had a copy).
const DEVICE_MIGRATIONS = ['2026_11_14_000507_create_signed_in_devices_table', '2026_11_14_000508_add_user_foreign_key_to_signed_in_devices_table'];
// What `migrate` runs on an app upgraded from 0.17, in order: the renames and the devices pair.
// 0.100 (early-access only, so not in an upgraded app without it): when the kit last contacted an early-access requester (the retention prune counts from it).
const EARLY_ACCESS_CONTACT = ['2026_12_07_001001_add_last_contacted_at_to_early_access_requests'];
// 0.190 (core, so in every upgraded app): the "Stop these emails" suppressions (Tey\Kit\Mail\MailSuppressions), an infrastructure table created by the package alone.
const MAIL_SUPPRESSIONS = ['2026_12_25_000103_create_mail_suppressions_table', '2026_12_26_000104_index_mail_suppressions_by_workspace'];
// 0.191: an index for each kit and Concierge foreign key that had none, one migration per feature with such keys (workspaces' covers its tables and
// Concierge's), the newest migrations. Deliver's is not in FEATURES, so not in an upgraded app.
const FK_INDEXES = ['2026_12_26_000213_add_missing_foreign_key_indexes', '2026_12_26_000306_add_missing_foreign_key_indexes', '2026_12_26_000610_add_missing_foreign_key_indexes'];
const DELIVER_FK_INDEXES = ['2026_12_26_000903_add_missing_foreign_key_indexes'];
const UPGRADE_MIGRATIONS = ['2026_11_14_000304_rename_access_tables', '2026_11_14_000506_rename_session_ui_tables', ...DEVICE_MIGRATIONS, '2026_11_14_000605_rename_mcp_tables', ...RENAMES_051, ...CONNECTION_WORKSPACES, ...MAIL_SUPPRESSIONS, ...FK_INDEXES];
// Kept as they are: the domain tables (app-owned in 0.19), app_meta and app_adoptions (kit_meta and kit_adoptions before 0.43).
const UNTOUCHED = ['app_meta', 'app_adoptions', 'kit_security_events', 'complimentary_grants', 'workspaces'];

function check(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

/**
 * A synthetic app with the kit's FEATURES, its own users table and its own database, and the given files (path => bytes) and kit config.
 *
 * @param  array<string, string>  $files
 * @param  array<string, mixed>  $kit
 */
function host(array $files = [], array $kit = []): Application
{
    $root = sys_get_temp_dir().'/kit-migrations-'.bin2hex(random_bytes(8));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs', 'config', 'database/migrations'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    touch($root.'/database/database.sqlite');
    $connection = ['driver' => 'sqlite', 'database' => $root.'/database/database.sqlite', 'prefix' => '', 'foreign_key_constraints' => false];
    touch($root.'/database/other.sqlite');
    $other = ['database' => $root.'/database/other.sqlite'] + $connection;
    if (getenv('DB_CONNECTION') === 'pgsql') {
        $schema = 'kit_migrations_'.(++$GLOBALS['schemas']);
        $connection = ['driver' => 'pgsql', 'host' => getenv('DB_HOST') ?: '127.0.0.1', 'port' => getenv('DB_PORT') ?: '5432', 'database' => getenv('DB_DATABASE') ?: 'kit_adopt_check', 'username' => getenv('DB_USERNAME') ?: 'postgres', 'password' => getenv('DB_PASSWORD') ?: '', 'charset' => 'utf8', 'prefix' => '', 'search_path' => $schema, 'sslmode' => 'prefer'];
        $pdo = new PDO('pgsql:host='.$connection['host'].';port='.$connection['port'].';dbname='.$connection['database'], $connection['username'], $connection['password']);
        $pdo->exec('drop schema if exists '.$schema.' cascade; create schema '.$schema);
        $pdo->exec('drop schema if exists '.$schema.'_other cascade; create schema '.$schema.'_other');
        $other = ['search_path' => $schema.'_other'] + $connection;
    }
    file_put_contents($root.'/database/migrations/0001_01_01_000000_create_users_table.php', "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::create('users', fn (\$t) => \$t->id());\n    }\n};\n");
    foreach ($files as $path => $bytes) {
        @mkdir(dirname($root.'/'.$path), 0700, true);
        file_put_contents($root.'/'.$path, $bytes);
    }
    file_put_contents($root.'/config/kit.php', '<?php return '.var_export($kit + ['features' => FEATURES, 'models' => ['user' => User::class], 'routes' => ['mcp' => ['enabled' => false]]], true).';');
    file_put_contents($root.'/config/database.php', '<?php return '.var_export(['default' => 'kit', 'migrations' => ['table' => 'migrations'], 'connections' => ['kit' => $connection, 'other' => $other]], true).';');
    file_put_contents($root.'/config/cache.php', "<?php return ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]];");
    file_put_contents($root.'/config/app.php', '<?php return '.var_export(['env' => 'testing', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC'], true).';');
    file_put_contents($root.'/config/permission.php', '<?php return '.var_export(['teams' => false, 'table_names' => ['roles' => 'roles', 'permissions' => 'permissions', 'model_has_permissions' => 'model_has_permissions', 'model_has_roles' => 'model_has_roles', 'role_has_permissions' => 'role_has_permissions'], 'column_names' => ['role_pivot_key' => null, 'permission_pivot_key' => null, 'model_morph_key' => 'model_id', 'team_foreign_key' => 'team_id']], true).';');
    $app = Application::configure($root)->withMiddleware(fn ($m) => null)->withExceptions(fn ($e) => null)->withProviders([FeaturesServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();
    // Every app's index and foreign key names, checked against MySQL's limit at the end.
    global $indexNames;
    $indexNames ??= [];
    (require __DIR__.'/fixtures/index-names.php')($app, $indexNames);

    return $app;
}

/** The app copies kit:add wrote for every feature: each package baseline at database/migrations/kit/<feature>/, under its name or a stamp. */
function copies(string $stamp = '0001_01_02'): array
{
    $files = [];
    foreach (FEATURES as $id) {
        foreach (glob(PACKAGE.'/'.$id.'/0001_01_02_*.php') ?: [] as $file) {
            $files['database/migrations/kit/'.$id.'/'.$stamp.substr(basename($file), 10)] = (string) file_get_contents($file);
        }
    }

    return $files;
}

/** @return list<string> the file names the app's migrator lists from the kit's database/migrations/<feature> */
function listed(Application $app, string $id): array
{
    $migrator = $app->make('migrator');

    return array_values(array_map('basename', array_filter($migrator->getMigrationFiles($migrator->paths()), fn (string $file): bool => realpath(dirname($file)) === realpath(PACKAGE.'/'.$id))));
}

/** Runs `migrate`; returns the migrations it ran, in order. */
function migrate(Application $app, array $options = []): array
{
    $before = Schema::hasTable('migrations') ? $app['db']->table('migrations')->pluck('migration')->all() : [];
    $code = $app->make(Kernel::class)->call('migrate', ['--force' => true] + $options);
    if ($code !== 0) {
        throw new RuntimeException('migrate exited '.$code.': '.$app->make(Kernel::class)->output());
    }

    return array_values(array_diff($app['db']->table('migrations')->orderBy('id')->pluck('migration')->all(), $before));
}

/** Runs only the host's own migrations and the app's copies, as `migrate` did before 0.18. */
function migrate017(Application $app): array
{
    $paths = [$app->databasePath('migrations'), ...array_map(fn (string $id): string => $app->databasePath('migrations/kit/'.$id), FEATURES)];

    return migrate($app, ['--path' => array_filter($paths, 'is_dir'), '--realpath' => true]);
}

/** Runs $write with foreign keys unchecked: SQLite runs with them off; PostgreSQL skips their triggers for this session (the CI role is a superuser). */
function unchecked(Closure $write): mixed
{
    $pgsql = Schema::getConnection()->getDriverName() === 'pgsql';
    if ($pgsql) {
        Schema::getConnection()->statement('set session_replication_role = replica');
    }
    try {
        return $write();
    } finally {
        if ($pgsql) {
            Schema::getConnection()->statement('set session_replication_role = origin');
        }
    }
}

/** Three synthetic rows for a table, every column filled with a value of its type that differs per row. Their keys point at no row. */
function seed(string $table): void
{
    unchecked(function () use ($table): void {
        foreach ([1, 2, 3] as $row) {
            $values = [];
            foreach (Schema::getColumns($table) as $column) {
                $type = strtolower((string) $column['type_name']);
                $values[$column['name']] = match (true) {
                    str_contains($type, 'int') => $row * 7 + strlen($column['name']),
                    str_contains($type, 'bool') => $row % 2 === 1,
                    str_contains($type, 'json') => json_encode(['row' => $row, 'column' => $column['name']]),
                    str_contains($type, 'date') || str_contains($type, 'time') => sprintf('2026-0%d-1%d 12:3%d:00', $row, $row, $row),
                    str_contains($type, 'float') || str_contains($type, 'double') || str_contains($type, 'numeric') || str_contains($type, 'decimal') => $row + 0.5,
                    $type === 'uuid' => sprintf('00000000-0000-4000-8000-%012d', $row * 100 + strlen($column['name'])),
                    default => substr(md5($column['name']), 0, 5).$row,
                };
            }
            Schema::getConnection()->table($table)->insert($values);
        }
    });
}

/**
 * Each foreign key on the database's tables (but the host's users) that no index covers: none whose leading columns are the key's, nor a unique one on a
 * leading part of it. PostgreSQL and SQLite never index a foreign key themselves, so each delete of the row it points at scans the table.
 *
 * @return list<string> table(columns)
 */
function unindexed(): array
{
    $bare = [];
    foreach (array_diff(array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name'), ['users']) as $table) {
        $indexes = Schema::getIndexes($table);
        foreach (Schema::getForeignKeys($table) as $key) {
            $covered = array_filter($indexes, fn (array $index): bool => array_slice($index['columns'], 0, count($key['columns'])) === $key['columns'] || ($index['unique'] && array_slice($key['columns'], 0, count($index['columns'])) === $index['columns']));
            if ($covered === []) {
                $bare[] = $table.'('.implode(', ', $key['columns']).')';
            }
        }
    }
    sort($bare);

    return $bare;
}

/** @return list<array<string, mixed>> */
function rows(string $table): array
{
    return array_map(fn (object $row): array => (array) $row, Schema::getConnection()->table($table)->orderBy(Schema::getColumns($table)[0]['name'])->get()->all());
}

$schemas = 0;
try {
    // RLS guard: a kit migration that creates a table with a workspace_id must protect it (Rls::protect('table'), or a policy on it) in a kit migration.
    // UNVERIFIED_RLS is the frozen list docs/rls.md names as not yet verified under RLS (apps protect or except them); it only shrinks.
    $created = $protected = [];
    foreach (glob(PACKAGE.'/*/*.php') ?: [] as $file) {
        $code = (string) file_get_contents($file);
        foreach (preg_split("/(?=Schema::create\(')/", $code) as $part) {
            if (preg_match("/^Schema::create\('([a-z_]+)'/", $part, $m) && str_contains($part, "'workspace_id'")) {
                $created[$m[1]] = basename($file);
            }
        }
        preg_match_all("/Rls::protect\('([a-z_]+)'|policy '\.Rls::(?:POLICY|ISOLATION)\.' on ([a-z_]+)/", $code, $found);
        $protected = [...$protected, ...array_filter($found[1]), ...array_filter($found[2])];
        // A table a kit migration renames is protected under its new name.
        if (preg_match_all("/'(kit_[a-z_]+)' => '([a-z_]+)'/", $code, $renames)) {
            $renamed = array_combine($renames[2], $renames[1]);
        }
        if (preg_match_all("/foreach \(\[([^\]]+)\] as \\\$table => /", $code, $loops) && str_contains($code, 'Rls::protect($table')) {
            foreach ($loops[1] as $list) {
                preg_match_all("/'([a-z_]+)' =>/", $list, $keys);
                $protected = [...$protected, ...$keys[1]];
            }
        }
    }
    $protected = [...$protected, ...array_values(array_intersect_key($renamed ?? [], array_flip($protected)))];
    // Each created table under the name it ends with: the package's dated renames (TABLES) applied.
    $final = [];
    foreach (glob(PACKAGE.'/*/2026_*_rename_*.php') ?: [] as $file) {
        preg_match('/TABLES = \[(.*?)\];/s', (string) file_get_contents($file), $list);
        preg_match_all("/'([a-z_]+)' => '([a-z_]+)'/", $list[1] ?? '', $pairs);
        $final += array_combine($pairs[1], $pairs[2]);
    }
    $created = array_combine(array_map(fn (string $table): string => $final[$table] ?? $table, array_keys($created)), $created);
    // Shared by design (read before a workspace is chosen): the shipped kit.tenancy.rls.except, which docs/rls.md lists table by table.
    $shared = (require __DIR__.'/../config/kit.php')['tenancy']['rls']['except'];
    $bare = array_diff(array_keys($created), $protected, UNVERIFIED_RLS, $shared);
    check(count($created) >= 20 && $bare === [], 'every kit table with a workspace_id is protected by a kit migration, shared in the shipped rls.except, or on the frozen unverified list (bare: '.implode(', ', $bare).')');
    check(array_diff(UNVERIFIED_RLS, array_keys($created)) === [] && array_intersect(UNVERIFIED_RLS, $protected) === [], 'the unverified list names only unprotected kit tables (drop a table from it once protected)');
    check(count(array_intersect(['kit_tags', 'kit_taggables', 'kit_flag_dismissals', 'tags', 'taggables', 'flag_dismissals'], array_unique($protected))) === 6, 'the flag and tag tables are protected');
    // The package baselines are the catalog's migration stubs: the same names kit:add gave its copies, the same bytes. Only new migrations are package-only.
    $stubs = [];
    foreach (glob(__DIR__.'/../resources/features/*/migrations/*.php.stub') ?: [] as $stub) {
        $stubs[basename(dirname($stub, 2)).'/'.basename($stub, '.stub')] = hash_file('sha256', $stub);
    }
    $package = [];
    foreach (glob(PACKAGE.'/*/*.php') ?: [] as $file) {
        $package[basename(dirname($file)).'/'.basename($file)] = hash_file('sha256', $file);
    }
    $baselines = array_filter($package, fn (string $path): bool => str_contains($path, '/0001_01_02_'), ARRAY_FILTER_USE_KEY);
    echo 'Database: '.(getenv('DB_CONNECTION') === 'pgsql' ? 'pgsql' : 'sqlite')."\n";
    check($stubs !== [] && $baselines === $stubs, 'every package baseline is a catalog stub at the same feature, name and bytes ('.count($stubs).')');
    $others = array_map(fn (string $path): string => basename($path, '.php'), array_keys(array_diff_key($package, $baselines)));
    sort($others);
    $expectedOthers = [...UPGRADE_MIGRATIONS, ...EARLY_ACCESS_CONTACT, ...DELIVER_FK_INDEXES];
    sort($expectedOthers);
    check($others === $expectedOthers, 'the package\'s only other migrations are the 0.18 renames, one per feature, 0.23\'s signed_in_devices pair, 0.51\'s renames, 0.76\'s connection workspaces, 0.100\'s early-access contact date, 0.190\'s mail suppressions and 0.191\'s foreign key indexes');

    // A fresh app on 0.18 (no copies): the package's migrations run once each, and end at the new names.
    $fresh = host();
    $ran = migrate($fresh);
    check(count($ran) === count(array_unique($ran)) && array_diff(array_map(fn (string $path): string => basename($path, '.php'), array_keys(array_filter($package, fn ($hash, string $path): bool => in_array(dirname($path), FEATURES, true), ARRAY_FILTER_USE_BOTH))), $ran) === [], 'a fresh app runs each of its features\' package migrations once ('.count($ran).')');
    check(array_filter(RENAMES, fn (string $to, string $from): bool => Schema::hasTable($from) || ! Schema::hasTable($to), ARRAY_FILTER_USE_BOTH) === [] && array_filter(UNTOUCHED, fn (string $table): bool => $table !== 'app_adoptions' && ! Schema::hasTable($table)) === [], 'a fresh database has each infrastructure table under its new name only, and the domain tables and app_meta as they were');
    check(migrate($fresh) === [], 'a second migrate runs nothing');
    // No `kit` in the schema (0.43): after a fresh migrate, a table or policy named with `kit` is only one of the domain tables an app's adopt
    // migration renames (KIT_DOMAIN, frozen: it only shrinks) or, for a policy, Rls::POLICY on the tables phase B renames.
    $kitNamed = array_values(array_diff(array_filter(array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name'), fn (string $t): bool => str_contains($t, 'kit')), KIT_DOMAIN));
    check($kitNamed === [], 'a fresh app has no table named with kit but the frozen domain tables (got: '.implode(', ', $kitNamed).')');
    check(listed($fresh, 'shell') === [], 'a feature with no migrations loads none');
    $migrator = $fresh->make('migrator');
    check($migrator instanceof PackageMigrator && preg_grep('/\.php\z/', $migrator->paths()) === [] && in_array(PackageMigrator::directory('session-ui'), $migrator->paths(), true), 'the migrator registers each feature\'s package directory, never a single file');

    // An app upgraded from 0.17: its copies ran, with rows in every table. migrate runs no baseline again: only the renames, which keep every row.
    $upgraded = host(copies());
    $ran017 = migrate017($upgraded);
    check(count($ran017) > 20 && preg_grep('/rename/', $ran017) === [], 'the 0.17 app ran its copies ('.count($ran017).')');
    $seeded = [];
    foreach (array_keys(RENAMES) as $table) {
        seed($table);
        $seeded[$table] = rows($table);
    }
    // 0.82 backfills mcp_connections.created_at from each connection's earliest approval audit entry: two for the first, none for the rest, one for a connection that is gone.
    $approved = fn (int $connection, string $at) => unchecked(fn () => Schema::getConnection()->table('audit_events')->insert(['actor_id' => 1, 'workspace_id' => 1, 'event' => 'workspace.connection.approved', 'details' => json_encode(['connection_id' => $connection]), 'created_at' => $at]));
    $firstConnection = (int) $seeded['connections'][0]['id'];
    $approved($firstConnection, '2026-05-02 09:00:00');
    $approved($firstConnection, '2026-04-01 08:00:00');
    $approved(999999, '2026-03-01 08:00:00');
    check(count($seeded['kit_user_state']) === 3 && $seeded['kit_user_state'][0] !== $seeded['kit_user_state'][1], 'each old table holds three distinct synthetic rows');
    $ran = migrate($upgraded);
    check($ran === UPGRADE_MIGRATIONS, 'after the upgrade migrate runs only the renames and the signed_in_devices pair: no baseline runs twice ('.implode(', ', $ran).')');
    foreach (RENAMES as $from => $to) {
        // 0.76 adds mcp_intents.workspace_id (each intent takes its connection's workspace): compared without it, then checked on its own.
        // 0.77 adds mcp_connections.all_workspaces, null on every upgraded connection: compared without it, then checked on its own.
        // 0.82 adds mcp_connections.created_at and updated_at: compared without them too, then checked on their own.
        $added = ['mcp_intents' => ['workspace_id'], 'mcp_connections' => ['all_workspaces', 'created_at', 'updated_at']][$to] ?? [];
        $after = array_map(fn (array $row): array => array_diff_key($row, array_flip($added)), rows($to));
        check(! Schema::hasTable($from) && $after === $seeded[$from], $from.' is now '.$to.', with the same '.count($seeded[$from]).' rows, column for column');
    }
    $connectionsOf = array_column(rows('mcp_connections'), 'workspace_id', 'id');
    check(array_filter(array_column(rows('mcp_connections'), 'all_workspaces')) === [], 'no upgraded connection covers every workspace: all_workspaces stays null');
    $made = array_column(rows('mcp_connections'), 'created_at', 'id');
    check(str_starts_with((string) $made[$firstConnection], '2026-04-01 08:00:00') && array_filter(array_diff_key($made, [$firstConnection => true])) === [] && array_filter(array_column(rows('mcp_connections'), 'updated_at')) === [], 'an upgraded connection takes created_at from its earliest approval audit entry; one with none, and every updated_at, stay null');
    $live = array_filter($connectionsOf, fn ($workspace): bool => in_array($workspace, array_column(rows('workspaces'), 'id'), true));
    check(array_filter(rows('mcp_intents'), fn (array $row): bool => $row['workspace_id'] !== ($connectionsOf[$row['connection_id']] ?? null)) === [], 'each upgraded intent takes its connection\'s workspace');
    check(count(rows('mcp_connection_workspaces')) === count($live) && array_filter(rows('mcp_connection_workspaces'), fn (array $row): bool => $row['workspace_id'] !== $connectionsOf[$row['connection_id']] || $row['added_via'] !== 'backfill') === [], 'each upgraded connection whose workspace exists backfills to exactly one row in it ('.count($live).' of '.count($connectionsOf).')');
    $id = unchecked(fn (): int => Schema::getConnection()->table('user_state')->insertGetId(['user_id' => $seeded['kit_user_state'][0]['user_id'], 'workspace_id' => 0, 'key' => 'after-rename', 'value' => 'v']));
    check($id > 0 && ! in_array($id, array_column($seeded['kit_user_state'], 'id'), true), 'a renamed table still numbers new rows itself (its id sequence came along)');
    $names = $upgraded['db']->table('migrations')->pluck('migration')->all();
    check(count($names) === count(array_unique($names)), 'the migrations table names each migration once');
    check(Schema::hasTable('signed_in_devices') && Schema::getForeignKeys('signed_in_devices') !== [] && rows('signed_in_devices') === [], 'and signed_in_devices is created, empty, with its user foreign key');
    $upgraded->make(Kernel::class)->call('migrate:rollback', ['--force' => true, '--step' => count(UPGRADE_MIGRATIONS)]);
    check(array_filter(RENAMES, fn (string $to, string $from): bool => ! Schema::hasTable($from) || Schema::hasTable($to), ARRAY_FILTER_USE_BOTH) === [] && rows('kit_mcp_runs') === $seeded['kit_mcp_runs'] && ! Schema::hasTable('signed_in_devices'), 'rolling the renames and the devices pair back restores the old names and rows, and drops signed_in_devices');

    // An edited copy is the one that runs, on a fresh database too, and its package twin never does.
    $files = copies();
    $edited = 'database/migrations/kit/session-ui/0001_01_02_000502_create_kit_user_state_table.php';
    $files[$edited] = str_replace("\$t->text('value')->nullable();", "\$t->text('value')->nullable();\n            \$t->string('edited_by_the_app')->nullable();", $files[$edited]);
    check(str_contains($files[$edited], 'edited_by_the_app'), 'the fixture edits the app\'s copy of the user state migration');
    $app = host($files);
    $ran = migrate($app);
    check(Schema::hasColumn('user_state', 'edited_by_the_app') && count(array_keys($ran, '0001_01_02_000502_create_kit_user_state_table', true)) === 1 && count($ran) === count(array_unique($ran)), 'the app\'s edited copy runs, once, and the package\'s file of that name does not; the rename still follows');
    check(listed($app, 'session-ui') === ['2026_11_14_000506_rename_session_ui_tables.php', ...array_map(fn (string $name): string => $name.'.php', DEVICE_MIGRATIONS)], 'the migrator lists the rename and the devices pair beside the app\'s copies, and not their baselines');
    $files = $app->make('migrator')->getMigrationFiles($app->make('migrator')->paths());
    check(realpath($files['0001_01_02_000502_create_kit_user_state_table']) === realpath($app->basePath($edited)), 'the migration of that name is the app\'s edited copy');

    // A host that adopted its own tables got its copies stamped (`<stamp>_<order>_<name>.php`): the package's baseline of each is not loaded either.
    $stamped = host(copies('2026_03_04_050607'));
    $loaded = listed($stamped, 'session-ui');
    check($loaded === ['2026_11_14_000506_rename_session_ui_tables.php', ...array_map(fn (string $name): string => $name.'.php', DEVICE_MIGRATIONS)], 'a stamped copy keeps its package baseline out; only the rename and the devices pair load ('.implode(', ', $loaded).')');
    $ran = migrate($stamped);
    check(preg_grep('/\A0001_01_02_/', $ran) === [] && count(preg_grep('/\A2026_03_04_050607_/', $ran)) === count(copies()), 'migrate on the stamped app runs its copies and no package baseline');

    // A stamped app upgraded from 0.17: its stamped copies ran, with rows. migrate re-runs no create: only the renames, which keep the rows.
    $stampedUpgrade = host(copies('2026_03_04_050607'));
    $ran017 = migrate017($stampedUpgrade);
    check(count(preg_grep('/\A2026_03_04_050607_/', $ran017)) === count(copies()) && preg_grep('/\A0001_01_02_/', $ran017) === [], 'the stamped 0.17 app ran its stamped copies ('.count($ran017).')');
    seed('kit_user_state');
    $stampedRows = rows('kit_user_state');
    $ran = migrate($stampedUpgrade);
    check($ran === UPGRADE_MIGRATIONS, 'after the upgrade the stamped app runs only the renames and the devices pair: no create runs again ('.implode(', ', $ran).')');
    check(! Schema::hasTable('kit_user_state') && rows('user_state') === $stampedRows, 'and kit_user_state\'s rows are in user_state, intact');
    check(migrate($stampedUpgrade) === [], 'a second migrate on the stamped app runs nothing');

    // An edited stamped copy is the one that runs, and its package twin never does.
    $files = copies('2026_03_04_050607');
    $edited = 'database/migrations/kit/session-ui/2026_03_04_050607_000502_create_kit_user_state_table.php';
    $files[$edited] = str_replace("\$t->text('value')->nullable();", "\$t->text('value')->nullable();\n            \$t->string('edited_by_the_app')->nullable();", $files[$edited]);
    check(str_contains($files[$edited], 'edited_by_the_app'), 'the fixture edits the app\'s stamped copy of the user state migration');
    $ran = migrate(host($files));
    check(Schema::hasColumn('user_state', 'edited_by_the_app') && in_array('2026_03_04_050607_000502_create_kit_user_state_table', $ran, true)
        && ! in_array('0001_01_02_000502_create_kit_user_state_table', $ran, true) && count($ran) === count(array_unique($ran)), 'the edited stamped copy runs, once, and the package\'s twin does not; the rename still follows');

    // A copy dated after the renames (kit:add stamped copies with the day it ran) was written for the old names, and on a fresh database runs after
    // them: each such copy runs, up or down, with its feature's rename undone around it, so it meets the old names and the database keeps the new ones.
    $late = host(copies('2026_12_01_000000'));
    $ran = migrate($late);
    check(array_search('2026_11_14_000506_rename_session_ui_tables', $ran, true) < array_search('2026_12_01_000000_000502_create_kit_user_state_table', $ran, true), 'on a fresh database the late copies run after the renames');
    check(array_filter(RENAMES, fn (string $to, string $from): bool => Schema::hasTable($from) || ! Schema::hasTable($to), ARRAY_FILTER_USE_BOTH) === [], 'and migrate still ends with every infrastructure table under its new name only');
    check(migrate($late) === [] && ! Schema::hasTable('kit_user_state'), 'a second migrate runs nothing');
    $newNamesOnly = fn (): bool => array_filter(RENAMES, fn (string $to, string $from): bool => Schema::hasTable($from) || ! Schema::hasTable($to), ARRAY_FILTER_USE_BOTH) === [];
    seed('mcp_runs');
    $kernel = $late->make(Kernel::class);
    // 0.191's, 0.190's and 0.76's package migrations (dated after these copies) are the newest, so they roll back first, with the last late copy after them.
    check($kernel->call('migrate:rollback', ['--force' => true, '--step' => 1 + count(CONNECTION_WORKSPACES) + count(MAIL_SUPPRESSIONS) + count(FK_INDEXES)]) === 0 && ! Schema::hasTable('mail_suppressions') && ! Schema::hasTable('mcp_connection_workspaces') && ! Schema::hasTable('mcp_runs') && ! Schema::hasTable('kit_mcp_runs') && Schema::hasTable('mcp_intents'), 'rolling back the last late copy drops the table it created, under its new name, and leaves the rest renamed');
    check(migrate($late) === ['2026_12_01_000000_000604_create_kit_mcp_runs_table', ...CONNECTION_WORKSPACES, ...MAIL_SUPPRESSIONS, ...FK_INDEXES] && $newNamesOnly(), 'migrating it again creates it, and the database ends with the new names only');
    // Every late copy of the features with renames (the newest migrations here), rolled back: not migrate:reset, since on PostgreSQL the audit key
    // onto workspaces blocks dropping it (README, Rolling back).
    $steps = count(preg_grep('#/kit/(access|session-ui|mcp)/#', array_keys(copies('2026_12_01_000000')))) + count(CONNECTION_WORKSPACES) + count(MAIL_SUPPRESSIONS) + count(FK_INDEXES);
    check($kernel->call('migrate:rollback', ['--force' => true, '--step' => $steps]) === 0 && array_filter([...array_keys(RENAMES), ...RENAMES], fn (string $table): bool => Schema::hasTable($table)) === [], 'rolling back every late access, session-ui and mcp copy ('.$steps.') runs each down, and leaves no renamed table under either name');
    check(count(migrate($late)) === $steps && $newNamesOnly(), 'migrating them again ends with the new names only');

    // migrate --database runs the late copies' renames on that connection, not the default one.
    $elsewhere = host(copies('2026_12_01_000000'));
    check($elsewhere->make(Kernel::class)->call('migrate', ['--force' => true, '--database' => 'other']) === 0, 'migrate --database=other runs the late app');
    check(array_filter(RENAMES, fn (string $to, string $from): bool => Schema::connection('other')->hasTable($from) || ! Schema::connection('other')->hasTable($to), ARRAY_FILTER_USE_BOTH) === [] && ! Schema::hasTable('migrations') && ! Schema::hasTable('user_state'), 'and the other connection ends with the new names only, the default untouched');

    // Both names present: the rename refuses, naming both, and changes nothing.
    $both = host(copies());
    migrate017($both);
    seed('kit_user_state');
    $kept = rows('kit_user_state');
    Schema::create('user_state', fn ($t) => $t->id());
    $refusal = null;
    try {
        migrate($both);
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check($refusal !== null && str_contains($refusal, 'Both kit_user_state and user_state exist') && str_contains($refusal, 'never merges'), 'with both kit_user_state and user_state present, migrate refuses, naming both');
    check(rows('kit_user_state') === $kept && rows('user_state') === [], 'and neither table is changed');
    // Every pair is checked before any table is renamed, so a database without transactional DDL is never left half renamed. up() and down() are
    // called directly here, with no transaction to roll a partial rename back.
    $partial = host(copies());
    migrate017($partial);
    $rename = require PACKAGE.'/session-ui/2026_11_14_000506_rename_session_ui_tables.php';
    Schema::create('account_deletions', fn ($t) => $t->id());
    $refusal = null;
    try {
        $rename->up();
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check(str_contains((string) $refusal, 'Both kit_account_deletions and account_deletions exist') && Schema::hasTable('kit_user_state') && ! Schema::hasTable('user_state'), 'a conflict on the second table refuses before the first is renamed');
    Schema::drop('account_deletions');
    $rename->up();
    check(Schema::hasTable('user_state') && Schema::hasTable('account_deletions') && ! Schema::hasTable('kit_user_state') && ! Schema::hasTable('kit_account_deletions'), 'with the conflict gone, both tables are renamed');
    Schema::create('kit_user_state', fn ($t) => $t->id());
    $refusal = null;
    try {
        $rename->down();
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check(str_contains((string) $refusal, 'Both user_state and kit_user_state exist') && Schema::hasTable('account_deletions') && ! Schema::hasTable('kit_account_deletions'), 'down checks every pair first too: a conflict on its last table leaves the first unrenamed');
    // 0.51's renames refuse the same way: with both names present, migrate names both and changes neither.
    foreach (['entitlements' => 'workspace_entitlements', 'connections' => 'mcp_connections'] as $from => $to) {
        $clash = host(copies());
        migrate017($clash);
        seed($from);
        $kept = rows($from);
        Schema::create($to, fn ($t) => $t->id());
        $refusal = null;
        try {
            migrate($clash);
        } catch (Throwable $error) {
            $refusal = $error->getMessage();
        }
        check(str_contains((string) $refusal, 'Both '.$from.' and '.$to.' exist') && rows($from) === $kept && rows($to) === [], 'with both '.$from.' and '.$to.' present, migrate refuses, naming both, and changes neither');
    }
    // An app that names its own entitlements table in kit.tables keeps it: the rename leaves it, and the kit reads it.
    $named = host(copies());
    migrate017($named);
    seed('entitlements');
    $kept = rows('entitlements');
    config(['kit.tables' => ['entitlement' => 'entitlements', 'complimentary_grant' => 'complimentary_grants']]);
    migrate($named);
    check(rows('entitlements') === $kept && ! Schema::hasTable('workspace_entitlements') && Tey\Kit\Features\Core\Kit::table('entitlement') === 'entitlements' && Schema::hasTable('mcp_connections'), 'with kit.tables.entitlement set, the rename leaves entitlements and its rows, and Kit::table() names it');
    // A host's own entitlements table, adopted in place, is not renamed: migrate refuses until config/kit.php names it.
    $hostTable = "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::create('entitlements', function (\$t) { \$t->id(); \$t->unsignedBigInteger('workspace_id'); \$t->string('kind'); \$t->timestamp('revoked_at')->nullable(); });\n    }\n};\n";
    $inPlace = host(['database/migrations/0001_01_01_000001_create_host_tables.php' => $hostTable]);
    $refusal = null;
    try {
        migrate($inPlace);
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check(str_contains((string) $refusal, 'adopted in place') && str_contains((string) $refusal, "'entitlement' => 'entitlements'") && Schema::hasTable('entitlements') && ! Schema::hasTable('workspace_entitlements'), 'a host entitlements table adopted in place is not renamed: migrate refuses, saying how to keep it');
    // The adopt flags come from config alone. On, with the host's table not there yet, the kit's migration refuses to create it, and says why.
    foreach (['workspaces' => 'workspaces', 'access' => 'roles'] as $flag => $table) {
        $adopting = host([], [$flag => ['adopt' => true]]);
        $refusal = null;
        try {
            migrate($adopting);
        } catch (Throwable $error) {
            $refusal = $error->getMessage();
        }
        check(str_contains((string) $refusal, 'kit.'.$flag.'.adopt is on') && ! Schema::hasTable($table), 'with kit.'.$flag.'.adopt on and no host '.$table.' table, migrate refuses and creates none');
    }
    // An adopting host with its own workspaces table: `migrate --pretend` shows the adoption's SQL and changes nothing.
    $pretending = host(['database/migrations/0001_01_01_000001_create_workspaces_table.php' => "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::create('workspaces', fn (\$t) => \$t->id());\n    }\n};\n"], ['workspaces' => ['adopt' => true]]);
    migrate($pretending, ['--path' => [$pretending->databasePath('migrations')], '--realpath' => true]);
    $kernel = $pretending->make(Kernel::class);
    $code = $kernel->call('migrate', ['--force' => true, '--pretend' => true]);
    $sql = $kernel->output();
    check($code === 0 && preg_match('/alter table "?workspaces"? add column "?provisioning_invitation_id"?/i', $sql) === 1 && ! str_contains($sql, 'create table "workspaces"'), 'migrate --pretend on an adopting host shows the columns it adds to the host\'s workspaces table, and no create');
    check(! Schema::hasColumn('workspaces', 'provisioning_invitation_id') && ! Schema::hasTable('user_state'), 'and it changes nothing');
    // 0.23's signed_in_devices: created on a fresh app, rolled back and run again. An app's own table of that name is never taken over: migrate refuses,
    // naming it, and leaves the app's table as it was.
    $devices = host();
    migrate($devices);
    $indexes = array_map(fn (array $index): array => [$index['columns'], $index['unique']], array_values(array_filter(Schema::getIndexes('signed_in_devices'), fn (array $index): bool => ! $index['primary'])));
    usort($indexes, fn (array $a, array $b): int => strcmp(implode(',', $a[0]), implode(',', $b[0])));
    check(Schema::getColumnListing('signed_in_devices') === ['id', 'user_id', 'session_hash', 'session_id', 'browser', 'platform', 'ip_prefix', 'country', 'remembered', 'created_at', 'last_seen_at'], 'a fresh app creates signed_in_devices with its eleven columns, and none for a full IP, a user agent or a workspace');
    check($indexes === [[['last_seen_at'], false], [['session_hash'], true], [['user_id', 'last_seen_at'], false]] && array_column(Schema::getForeignKeys('signed_in_devices'), 'foreign_table') === ['users'] && array_column(Schema::getForeignKeys('signed_in_devices'), 'on_delete') === ['cascade'], 'with the session hash unique, the list and prune indexes, and a cascading foreign key to users'.json_encode($indexes));
    $kernel = $devices->make(Kernel::class);
    check($kernel->call('migrate:rollback', ['--force' => true, '--step' => 5 + count(CONNECTION_WORKSPACES) + count(MAIL_SUPPRESSIONS) + count(FK_INDEXES)]) === 0 && ! Schema::hasTable('signed_in_devices') && ! Schema::hasTable('mcp_connection_workspaces') && ! Schema::hasTable('mail_suppressions') && Schema::hasTable('kit_mcp_runs') && Schema::hasTable('connections') && Schema::hasTable('entitlements'), 'rolling back the last ones (the mcp rename, the devices pair, 0.51\'s renames, 0.76\'s connection workspaces and 0.190\'s mail suppressions) drops signed_in_devices');
    check(migrate($devices) === [...DEVICE_MIGRATIONS, '2026_11_14_000605_rename_mcp_tables', ...RENAMES_051, ...CONNECTION_WORKSPACES, ...MAIL_SUPPRESSIONS, ...FK_INDEXES] && Schema::hasTable('signed_in_devices') && Schema::getForeignKeys('signed_in_devices') !== [], 'migrating again creates it once more, with its foreign key');
    $own = host(['database/migrations/0001_01_01_000001_create_signed_in_devices_table.php' => "<?php\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        Illuminate\\Support\\Facades\\Schema::create('signed_in_devices', function (\$t) { \$t->id(); \$t->string('push_token'); });\n    }\n};\n"]);
    $refusal = null;
    try {
        migrate($own);
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check(str_contains((string) $refusal, 'A signed_in_devices table already exists') && Schema::getColumnListing('signed_in_devices') === ['id', 'push_token'], 'with an app\'s own signed_in_devices table, migrate refuses, naming it, and leaves the app\'s table as it was');
    // 0.168: Concierge 0.16 creates the same table, foreign key included (concierge.devices). A synthetic copy of its migration runs in a batch of
    // its own, a device is signed in, then the kit's migrations run: the kit keeps the table and its row, adds no second key, and its rollback leaves
    // the table to Concierge's migration while that is still recorded.
    $conciergeMigration = "<?php\n\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        if (Schema::hasTable('signed_in_devices')) {\n            return;\n        }\n        Schema::create('signed_in_devices', function (\$t) {\n            \$t->id();\n            \$t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();\n            \$t->char('session_hash', 64)->unique();\n            \$t->text('session_id')->nullable();\n            \$t->string('browser', 40)->nullable();\n            \$t->string('platform', 40)->nullable();\n            \$t->string('ip_prefix', 45)->nullable();\n            \$t->char('country', 2)->nullable();\n            \$t->boolean('remembered')->default(false);\n            \$t->timestamp('created_at');\n            \$t->timestamp('last_seen_at');\n            \$t->index(['user_id', 'last_seen_at']);\n            \$t->index('last_seen_at');\n        });\n    }\n\n    public function down(): void\n    {\n        if (in_array('2026_11_14_000507_create_signed_in_devices_table', app('migration.repository')->getRan(), true)) {\n            return;\n        }\n        Schema::dropIfExists('signed_in_devices');\n    }\n};\n";
    $concierge = host(['database/migrations/2026_12_18_000001_create_signed_in_devices_table.php' => $conciergeMigration]);
    migrate($concierge, ['--path' => [$concierge->databasePath('migrations')], '--realpath' => true]);
    $concierge['db']->table('users')->insert(['id' => 1]);
    $concierge['db']->table('signed_in_devices')->insert(['user_id' => 1, 'session_hash' => str_repeat('a', 64), 'created_at' => '2026-12-18 09:00:00', 'last_seen_at' => '2026-12-18 09:30:00']);
    $device = rows('signed_in_devices');
    $refusal = null;
    try {
        $ran = migrate($concierge);
    } catch (Throwable $error) {
        $refusal = $error->getMessage();
    }
    check($refusal === null && array_intersect(DEVICE_MIGRATIONS, $ran) === DEVICE_MIGRATIONS, 'with Concierge\'s signed_in_devices already there, migrate runs the kit\'s devices pair ('.$refusal.')');
    check(rows('signed_in_devices') === $device && array_column(Schema::getForeignKeys('signed_in_devices'), 'columns') === [['user_id']], 'and keeps Concierge\'s table, its row and its one foreign key on user_id'.json_encode(array_column(Schema::getForeignKeys('signed_in_devices'), 'columns')));
    $kernel = $concierge->make(Kernel::class);
    check($kernel->call('migrate:rollback', ['--force' => true, '--step' => 5 + count(CONNECTION_WORKSPACES) + count(MAIL_SUPPRESSIONS) + count(FK_INDEXES)]) === 0 && ! Schema::hasTable('mcp_connection_workspaces') && rows('signed_in_devices') === $device && count(Schema::getForeignKeys('signed_in_devices')) === 1, 'rolling the kit\'s devices pair back leaves Concierge\'s table, its row and its foreign key');
    check(migrate($concierge) === [...DEVICE_MIGRATIONS, '2026_11_14_000605_rename_mcp_tables', ...RENAMES_051, ...CONNECTION_WORKSPACES, ...MAIL_SUPPRESSIONS, ...FK_INDEXES] && rows('signed_in_devices') === $device, 'and migrating again keeps them');
    // A key on user_id that is not the kit's (one that sets null on delete, alone or beside the kit's) is refused, and the table, its keys and its
    // row stay as they were.
    $otherKeys = [
        'a user_id key that sets null on delete' => str_replace('->cascadeOnDelete()', '->nullOnDelete()', $conciergeMigration),
        'a second user_id key, beside the kit\'s, that sets null on delete' => str_replace("\$t->char('session_hash'", "\$t->foreign('user_id', 'signed_in_devices_user_id_other')->references('id')->on('users')->nullOnDelete();\n            \$t->char('session_hash'", $conciergeMigration),
    ];
    foreach ($otherKeys as $label => $migration) {
        $otherKey = host(['database/migrations/2026_12_18_000001_create_signed_in_devices_table.php' => $migration]);
        migrate($otherKey, ['--path' => [$otherKey->databasePath('migrations')], '--realpath' => true]);
        $otherKey['db']->table('users')->insert(['id' => 1]);
        $otherKey['db']->table('signed_in_devices')->insert(['user_id' => 1, 'session_hash' => str_repeat('a', 64), 'created_at' => '2026-12-18 09:00:00', 'last_seen_at' => '2026-12-18 09:30:00']);
        $device = rows('signed_in_devices');
        $keys = Schema::getForeignKeys('signed_in_devices');
        $refusal = null;
        try {
            migrate($otherKey);
        } catch (Throwable $error) {
            $refusal = $error->getMessage();
        }
        check(str_contains((string) $refusal, 'signed_in_devices already has a foreign key on user_id that is not to users.id') && rows('signed_in_devices') === $device && Schema::getForeignKeys('signed_in_devices') === $keys && in_array('set null', array_column($keys, 'on_delete'), true), 'with '.$label.', migrate refuses, naming it, and leaves the table, its keys and its row as they were');
    }
    // IB's shape (0.48.2): stamped copies of workspaces up to 000210, written by kit:add before 000211 and 000212 existed, and a 0.19 adopt
    // migration that requires kit_meta. On a fresh database the package's 000211 runs after the stamped workspaces copies, not before them, and the
    // adopt migration finds its kit_meta though core's 000102 already named it app_meta; its record ends in app_meta.
    $since025 = ['unprefix_kit_tables.php', 'create_kit_tags_tables.php', 'unprefix_and_protect_tags_tables.php'];
    $stamped025 = array_filter(copies('2026_10_29_122619'), fn (string $path): bool => ! in_array(preg_replace('/\A(?:\d+_)+/', '', basename($path)), $since025, true), ARRAY_FILTER_USE_KEY);
    $adopt019 = "<?php\n\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Illuminate\\Database\\Migrations\\Migration\n{\n    public function up(): void\n    {\n        if (! Schema::hasTable('kit_meta')) {\n            throw new RuntimeException('kit_meta is missing');\n        }\n        DB::table('kit_meta')->insert(['key' => 'adopt.synthetic', 'value' => 'renamed']);\n    }\n\n    public function down(): void\n    {\n        DB::table('kit_meta')->where('key', 'adopt.synthetic')->delete();\n    }\n};\n";
    $ib = host($stamped025 + ['database/migrations/2026_11_14_032334_adopt_session_ui_tables.php' => $adopt019]);
    $ran = migrate($ib);
    check(array_search('2026_10_29_122619_000210_add_deleting_at_to_kit_workspaces_table', $ran, true) < array_search('0001_01_02_000211_create_kit_tags_tables', $ran, true)
        && array_search('0001_01_02_000211_create_kit_tags_tables', $ran, true) < array_search('0001_01_02_000212_unprefix_and_protect_tags_tables', $ran, true), 'on a fresh database the package\'s 000211 and 000212 run after the app\'s stamped workspaces copies ('.implode(', ', array_slice($ran, 0, 40)).')');
    check(Schema::hasTable('app_meta') && ! Schema::hasTable('kit_meta') && $ib['db']->table('app_meta')->where('key', 'adopt.synthetic')->value('value') === 'renamed', 'a 0.19 adopt migration that requires kit_meta runs on a fresh database, and its record is in app_meta');

    // An app on a 0.25 schema (its stamped copies ran, kit_meta still named so) that adds its 0.19 adopt migration with the upgrade: 000102 runs
    // first and renames kit_meta, and the adopt migration still runs.
    $up025 = host($stamped025);
    migrate017($up025);
    check(Schema::hasTable('kit_meta') && ! Schema::hasTable('app_meta'), 'the 0.25 app has kit_meta');
    file_put_contents($up025->databasePath('migrations/2026_11_14_032334_adopt_session_ui_tables.php'), $adopt019);
    $ran = migrate($up025);
    check(in_array('0001_01_02_000102_unprefix_kit_tables', $ran, true) && in_array('2026_11_14_032334_adopt_session_ui_tables', $ran, true) && $up025['db']->table('app_meta')->where('key', 'adopt.synthetic')->value('value') === 'renamed' && ! Schema::hasTable('kit_meta'), 'upgrading the 0.25 app runs 000102 and the 0.19 adopt migration, which records in app_meta');

    // Every catalog feature on one fresh database, migrated, then rolled back down to core and workspaces (rolling those back leaves audit_events' key to
    // workspaces, which PostgreSQL refuses). With every app above, no index or foreign key a kit migration names, by default or by hand, is too long for
    // MySQL and MariaDB, which refuse a name past 64 characters (PostgreSQL cuts it to 63, SQLite keeps it, so neither run here fails on its own).
    $every = host([], ['features' => array_map('basename', glob(__DIR__.'/../resources/features/*', GLOB_ONLYDIR))]);
    $ran = migrate($every);
    $foreignKeys = array_sum(array_map(fn (string $table): int => count(Schema::getForeignKeys($table)), array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name')));
    check($foreignKeys > 30 && unindexed() === [], 'with every feature migrated, each of the kit\'s '.$foreignKeys.' foreign keys has an index (unindexed: '.implode(', ', unindexed()).')');
    // Core's mail suppressions (0.190) and workspaces' foreign key indexes (0.191) are the newest migrations, so they roll back with the rest.
    $base = array_values(array_diff(['0001_01_01_000000_create_users_table', ...array_map(fn (string $file): string => basename($file, '.php'), [...listed($every, 'core'), ...listed($every, 'workspaces')])], [...MAIL_SUPPRESSIONS, ...FK_INDEXES]));
    check($every->make(Kernel::class)->call('migrate:rollback', ['--force' => true, '--step' => count(array_diff($ran, $base))]) === 0 && $every['db']->table('migrations')->pluck('migration')->all() === array_values(array_intersect($ran, $base)), 'every feature migrates on one fresh database and rolls back to core and workspaces ('.count($ran).' migrations)');
    // What a run of finalize's 000801 on MySQL or MariaDB left before its index was named: kit_finalize_confirmations and its foreign key, no index (error
    // 1059), the migration unrecorded. migrate again adds the index under its name; a table by that name with other columns stops it, naming them.
    $confirmations = function (array $extra = []): void {
        Schema::create('kit_finalize_confirmations', function ($t) use ($extra): void {
            $t->id();
            $t->foreignId('workspace_id')->constrained();
            foreach (['flow' => 64, 'subject_key' => 191, 'step' => 64, 'fingerprint' => 64, ...$extra] as $column => $length) {
                $t->string($column, $length);
            }
            $t->unsignedBigInteger('confirmed_by');
            $t->string('channel', 16);
            $t->timestamp('confirmed_at');
        });
    };
    $confirmations();
    $ran = migrate($every);
    $indexes = array_values(array_filter(Schema::getIndexes('kit_finalize_confirmations'), fn (array $index): bool => ! $index['primary']));
    check(in_array('0001_01_02_000801_create_kit_finalize_tables', $ran, true) && Schema::hasTable('kit_finalizations') && array_map(fn (array $index): array => [$index['name'], $index['columns']], $indexes) === [['kit_finalize_confirmations_subject_step_index', ['workspace_id', 'flow', 'subject_key', 'step', 'id']]] && count(Schema::getForeignKeys('kit_finalize_confirmations')) === 1, 'migrate after a finalize 000801 that stopped at its index adds the index under its name, one foreign key, and kit_finalizations');
    check($every->make(Kernel::class)->call('migrate:rollback', ['--force' => true, '--step' => count(array_diff($ran, $base))]) === 0 && ! Schema::hasTable('kit_finalize_confirmations'), 'and rolls back');
    $confirmations(['other' => 10]);
    $refused = rescue(fn () => migrate($every), fn (Throwable $error): string => $error->getMessage(), false);
    check(is_string($refused) && str_contains($refused, 'kit_finalize_confirmations already exists with the columns') && str_contains($refused, 'other') && ! Schema::hasTable('kit_finalizations'), 'a kit_finalize_confirmations of another shape stops 000801 before it creates anything, naming its columns');

    // 0.191, a feature at a time: an app on core alone has every key indexed; turning on workspaces, mcp, access and deliver (with finalize, which it
    // needs) later, their own migrations index their tables, though none of those tables existed at the first migrate.
    $later = host([], ['features' => ['core']]);
    migrate($later);
    check(! Schema::hasTable('role_has_permissions') && ! Schema::hasTable('tags') && unindexed() === [], 'an app on core alone has an index on each of its foreign keys (unindexed: '.implode(', ', unindexed()).')');
    $kitConfig = require $later->configPath('kit.php');
    file_put_contents($later->configPath('kit.php'), '<?php return '.var_export(['features' => ['core', 'workspaces', 'mcp', 'access', 'finalize', 'deliver']] + $kitConfig, true).';');
    $later = Application::configure($later->basePath())->withMiddleware(fn ($m) => null)->withExceptions(fn ($e) => null)->withProviders([FeaturesServiceProvider::class])->create();
    $later->make(Kernel::class)->bootstrap();
    $ran = migrate($later);
    check(array_values(array_intersect($ran, [...FK_INDEXES, ...DELIVER_FK_INDEXES])) === [...FK_INDEXES, ...DELIVER_FK_INDEXES] && Schema::hasTable('tags') && Schema::hasTable('mcp_runs') && Schema::hasTable('kit_delivery_events') && unindexed() === [], 'with workspaces, mcp, access and deliver turned on later, their own migrations index their tables (unindexed: '.implode(', ', unindexed()).')');

    // 0.191 on an app with Concierge's tables (its migrations as published, after the kit's, support access and owner invitations on): each of
    // Concierge's foreign keys gets an index, but where one already covers it (an app's own, under its own name); a second run adds none.
    $withConcierge = host();
    migrate($withConcierge);
    require_once __DIR__.'/fixtures/host-app/app/Models/User.php';
    config(['concierge' => require __DIR__.'/../config/defaults/concierge.php', 'concierge.models.user' => App\Models\User::class]);
    // Concierge's index names are its own (before 0.20.5 one was 75 characters), so the 64-character check below covers only the kit's.
    $kitIndexNames = $indexNames;
    foreach (['create_concierge_tables', 'create_concierge_user_accounts_table', 'update_concierge_invitations_with_message', 'update_concierge_invitations_with_acceptor', 'update_concierge_invitations_with_scope', 'update_concierge_tables_to_plain_names', 'update_invitations_with_send_failed_at', 'create_signed_in_devices_table', 'stamp_tenant_tables', 'update_tables_to_descriptive_names', 'create_concierge_tenant_invitations_table', 'update_concierge_tenant_invitations_to_owner_invitations', 'create_concierge_support_access_tables'] as $published) {
        (require __DIR__.'/../vendor/tey/concierge/database/migrations/'.$published.'.php')->up();
    }
    $indexNames = $kitIndexNames;
    $conciergeBare = unindexed();
    Schema::table('support_grants', fn ($t) => $t->index(['user_id', 'expires_at'], 'support_grants_by_user'));
    $fkIndexes = require PACKAGE.'/workspaces/'.FK_INDEXES[0].'.php';
    $fkIndexes->up();
    $indexed = fn (): array => array_merge(...array_map(fn (string $table): array => array_column(Schema::getIndexes($table), 'columns', 'name'), array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name')));
    $once = $indexed();
    check(count($conciergeBare) >= 20 && in_array('member_invitations(accepted_membership_id)', $conciergeBare, true) && unindexed() === [], 'Concierge\'s '.count($conciergeBare).' unindexed foreign keys each get an index (unindexed: '.implode(', ', unindexed()).')');
    check(isset($once['support_grants_by_user'], $once['member_invitations_accepted_membership_id_index']) && ! isset($once['support_grants_user_id_index']), 'under Laravel\'s name for it, but none beside an app\'s own index that covers the key');
    $fkIndexes->up();
    check($indexed() === $once, 'and a second run adds none');

    $tooLong = array_filter(array_keys($indexNames), fn (string $name): bool => strlen($name) > 64);
    check(count($indexNames) > 80 && $tooLong === [], 'no index or foreign key name is longer than MySQL\'s and MariaDB\'s 64 characters ('.count($indexNames).' names'.($tooLong === [] ? '' : ': '.implode(', ', array_map(fn (string $name): string => $name.' ('.$indexNames[$name].', '.strlen($name).')', $tooLong))).')');
    echo 'Package migrations and the 0.18 and 0.51 renames on '.(getenv('DB_CONNECTION') === 'pgsql' ? 'PostgreSQL (throwaway schemas)' : 'SQLite files').", synthetic apps and rows. A consumer app is not covered here.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
