<?php

// The browser job's recorded account and session payloads (tests/fixtures/form-payloads, written by browser/run.mjs's Save tests) posted to the real routes,
// as the page sends them (X-Inertia, a JSON body, or multipart with the photo's own bytes), by a signed-in person on SQLite memory: Account › Profile and its
// photo and date & time, Password, Security (two-factor on, confirmed and off, recovery codes, passkeys renamed and removed, one device and the other sessions signed out), Delete account, the
// welcome flow's timezone and photo steps, and the notes wall as a member of a synthetic workspace. Each must answer with a redirect, no validation errors,
// and the values stored. Two values are the server's, not the page's, and are swapped in: the authenticator app's TOTP code (computed from the secret the
// enable step stored), and nothing else. A passkey's credential needs a real authenticator's attestation, so its fixture is checked for the field names
// laravel/passkeys validates and is refused only by the ceremony's verification, not as a malformed form. Real Concierge, Fortify, laravel/passkeys,
// medialibrary (a temp disk) and the database session driver; no network, no mail sent (the array mailer).
use Illuminate\Auth\AuthServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Auth\Passwords\PasswordResetServiceProvider;
use Illuminate\Bus\BusServiceProvider;
use Illuminate\Cache\CacheServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieServiceProvider;
use Illuminate\Database\DatabaseServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\EncryptionServiceProvider;
use Illuminate\Events\EventServiceProvider;
use Illuminate\Filesystem\FilesystemServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Providers\FoundationServiceProvider;
use Illuminate\Hashing\HashServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\MailServiceProvider;
use Illuminate\Notifications\NotificationServiceProvider;
use Illuminate\Pipeline\PipelineServiceProvider;
use Illuminate\Queue\QueueServiceProvider;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\RoutingServiceProvider;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionServiceProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\TranslationServiceProvider;
use Illuminate\Validation\ValidationServiceProvider;
use Illuminate\View\ViewServiceProvider;
use Inertia\ServiceProvider;
use InertiaUI\Modal\ModalServiceProvider;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\PasskeysServiceProvider;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\PassportServiceProvider;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PennantServiceProvider;
use Monolog\Handler\NullHandler;
use PragmaRX\Google2FA\Google2FA;
use Spatie\LaravelData\LaravelDataServiceProvider;
use Spatie\LaravelSettings\LaravelSettingsServiceProvider;
use Spatie\MediaLibrary\MediaLibraryServiceProvider;
use Spatie\Multitenancy\MultitenancyServiceProvider;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\PermissionServiceProvider;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tey\Concierge\Actions\SyncRoleDefinitions;
use Tey\Concierge\Concierge;
use Tey\Concierge\ConciergeServiceProvider;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Enums\MembershipStatus;
use Tey\Concierge\Support\ConciergeModels;
use Tey\Kit\Features\Access\Console\SyncPermissionsCommand;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Clock;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\Account\SignedInDevices;
use Tey\Kit\Features\SessionUi\Contracts\PurgesAccountData;
use Tey\Kit\Features\SessionUi\Http\Middleware\HandleInertiaRequests;
use Tey\Kit\Features\SessionUi\Welcome\Onboarding;
use Tey\Kit\Features\Workspaces\Concerns\HasWorkspaces;
use Tey\Kit\Features\Workspaces\Models\Workspace;
use Tey\Mod\ModServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function httpCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

class HttpUser extends Authenticatable implements Member, PasskeyUser
{
    use HasApiTokens, HasWorkspaces, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected $table = 'users';

    protected $guarded = [];

    public function getForeignKey()
    {
        return 'user_id';
    }
}

// The kit's concierge defaults name the host's App\Models\User.
class_alias(HttpUser::class, 'App\Models\User');

try {
    $base = sys_get_temp_dir().'/kit-account-payloads-'.bin2hex(random_bytes(4));
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($base)));
    mkdir($base.'/bootstrap/cache', 0777, true);
    mkdir($base.'/storage/framework/views', 0777, true);
    // The app's namespace, which the framework reads from composer.json.
    file_put_contents($base.'/composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');
    $app = new Application($base);
    $app->useStoragePath($base.'/storage');
    $app->singleton(Kernel::class, Illuminate\Foundation\Http\Kernel::class);
    $app->singleton(Illuminate\Contracts\Console\Kernel::class, Illuminate\Foundation\Console\Kernel::class);
    $app->singleton(ExceptionHandler::class, Handler::class);
    $app->instance('env', 'testing');
    $app->instance('config', $config = new Repository([
        'app' => ['name' => 'Kit', 'url' => 'https://kit.test', 'locale' => 'en', 'key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC', 'debug' => false, 'env' => 'testing'],
        'auth' => ['defaults' => ['guard' => 'web', 'passwords' => 'users'], 'guards' => ['web' => ['driver' => 'session', 'provider' => 'users']], 'providers' => ['users' => ['driver' => 'eloquent', 'model' => HttpUser::class]], 'passwords' => ['users' => ['provider' => 'users', 'table' => 'password_reset_tokens', 'expire' => 60, 'throttle' => 60]]],
        'cache' => ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']], 'prefix' => ''],
        // The database driver: Security's "Sign out other sessions" lists and ends sessions only with it.
        'session' => ['driver' => 'database', 'connection' => null, 'table' => 'sessions', 'lifetime' => 120, 'cookie' => 's', 'path' => '/', 'domain' => null, 'secure' => false, 'http_only' => true, 'same_site' => 'lax', 'partitioned' => false, 'lottery' => [0, 100], 'expire_on_close' => false, 'encrypt' => false],
        'view' => ['paths' => [], 'compiled' => $base.'/storage/framework/views'],
        'database' => ['default' => 'testing', 'connections' => ['testing' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false]]],
        'kit' => ['app_id' => null, 'features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui', 'notes'], 'models' => ['user' => HttpUser::class], 'capabilities' => ['workspace.settings' => true, 'workspace.dashboard' => true, 'workspace.notes' => true], 'lifecycle' => ['account_delete' => true]],
        'fortify' => ['guard' => 'web', 'features' => [Features::updateProfileInformation(), Features::updatePasswords(), Features::twoFactorAuthentication(), Features::passkeys()]],
        'fortify-options' => ['two-factor-authentication' => ['confirm' => true, 'confirmPassword' => false]],
        'filesystems' => ['default' => 'local', 'disks' => ['local' => ['driver' => 'local', 'root' => $base.'/storage/app/private', 'throw' => false], 'public' => ['driver' => 'local', 'root' => $base.'/storage/app/public', 'url' => 'https://kit.test/storage', 'visibility' => 'public', 'throw' => false]]],
        'queue' => ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']]],
        'mail' => ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']], 'from' => ['address' => 'platform@kit.test', 'name' => 'Kit']],
        'logging' => ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => NullHandler::class]]],
    ]));
    $app->instance('request', Request::create('https://kit.test'));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    foreach ([
        FoundationServiceProvider::class, EventServiceProvider::class, PasswordResetServiceProvider::class, FilesystemServiceProvider::class, CacheServiceProvider::class,
        DatabaseServiceProvider::class, RoutingServiceProvider::class, AuthServiceProvider::class,
        SessionServiceProvider::class, ViewServiceProvider::class, TranslationServiceProvider::class,
        ValidationServiceProvider::class, EncryptionServiceProvider::class, CookieServiceProvider::class,
        BusServiceProvider::class, HashServiceProvider::class, PipelineServiceProvider::class, QueueServiceProvider::class, MailServiceProvider::class, NotificationServiceProvider::class,
        ModServiceProvider::class, PermissionServiceProvider::class, MultitenancyServiceProvider::class, LaravelSettingsServiceProvider::class, LaravelDataServiceProvider::class,
        PennantServiceProvider::class, FeaturesServiceProvider::class, ConciergeServiceProvider::class, PassportServiceProvider::class, PasskeysServiceProvider::class, FortifyServiceProvider::class, ServiceProvider::class, ModalServiceProvider::class, MediaLibraryServiceProvider::class,
    ] as $provider) {
        $app->register($provider);
    }
    $app->make(Registry::class);
    // The host's `web` group, with an Inertia middleware (the kit's plain one): session-ui's props are shared by its provider, not by a middleware.
    $app->make(Kernel::class)->setMiddlewareGroups(['web' => [StartSession::class, HandleInertiaRequests::class]]);
    $app->boot();
    $app['router']->aliasMiddleware('auth', Authenticate::class);
    $app['router']->aliasMiddleware('guest', RedirectIfAuthenticated::class);
    $app['router']->aliasMiddleware('throttle', ThrottleRequests::class);
    $app['router']->aliasMiddleware('password.confirm', RequirePassword::class);

    // Real tables: the host's users (with Fortify's two-factor columns), password reset tokens, sessions, Concierge's, spatie's, passkeys', medialibrary's and the kit's own stubs.
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password')->nullable();
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });
    Schema::create('password_reset_tokens', function (Blueprint $table) {
        $table->string('email')->primary();
        $table->string('token');
        $table->timestamp('created_at')->nullable();
    });
    Schema::create('sessions', function (Blueprint $table) {
        $table->string('id')->primary();
        $table->foreignId('user_id')->nullable()->index();
        $table->string('ip_address', 45)->nullable();
        $table->text('user_agent')->nullable();
        $table->longText('payload');
        $table->integer('last_activity')->index();
    });
    foreach (glob(dirname(__DIR__).'/vendor/laravel/passkeys/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    foreach (glob(dirname(__DIR__).'/database/migrations/*/*.php') as $file) {
        $stubs[basename($file)] = $file;
    }
    ksort($stubs);
    foreach (glob(dirname(__DIR__).'/vendor/tey/concierge/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    foreach (glob(dirname(__DIR__).'/vendor/laravel/passport/database/migrations/*.php') as $file) {
        (require $file)->up();
    }
    (require dirname(__DIR__).'/vendor/spatie/laravel-medialibrary/database/migrations/create_media_table.php.stub')->up();
    foreach ($stubs as $file) {
        (require $file)->up();
    }
    $app['router']->getRoutes()->refreshNameLookups();

    $config->set('concierge.roles', ['owner' => ['label' => 'Owner', 'grantable_by' => []], 'admin' => ['label' => 'Admin', 'grantable_by' => ['owner']], 'member' => ['label' => 'Member', 'grantable_by' => ['owner', 'admin']]]);
    SyncRoleDefinitions::run();
    $sync = new SyncPermissionsCommand;
    $sync->setLaravel($app);
    $registry = $app->make(Registry::class);
    $workspace = Workspace::create(['name' => 'Acme', 'slug' => 'acme']);
    $workspace->execute(function () use ($registry, $workspace): void {
        foreach ($registry->provisioners() as $provision) {
            $provision($workspace);
        }
    });

    $password = 'correct horse battery staple';
    $people = [];
    foreach (['robin', 'dana', 'sam', 'casey'] as $name) {
        $people[$name] = HttpUser::create(['name' => ucfirst($name).' Vale', 'email' => $name.'@example.test', 'email_verified_at' => now(), 'password' => Hash::make($password)]);
        ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $people[$name]->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($workspace, fn () => $people[$name]->assignRole('member'), [$people[$name]]);
    }
    // Dana owns no workspace, so her account can be deleted. The workspace's owner is someone else.
    $owner = HttpUser::create(['name' => 'Owen Example', 'email' => 'owner@example.test', 'email_verified_at' => now(), 'password' => Hash::make($password)]);
    ConciergeModels::membership()::query()->create(['workspace_id' => $workspace->id, 'user_id' => $owner->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
    app(Concierge::class)->context()->run($workspace, fn () => $owner->assignRole('owner'), [$owner]);
    $sync->run(new ArrayInput([]), new NullOutput);
    // This app's member role writes notes (the kit's defaults name only owner, admin and viewer), as in NotesCheck.
    $roles = app(PermissionRegistrar::class)->getRoleClass();
    $roles::query()->where('name', 'member')->get()->each(fn ($role) => $role->givePermissionTo(['workspace.notes.view', 'workspace.notes.manage']));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $workspace->refresh();

    $fixture = fn (string $name): array => json_decode((string) file_get_contents(dirname(__DIR__).'/tests/fixtures/form-payloads/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
    // A multipart field the browser recorded as { file, type, base64 }: the same bytes, as an uploaded file.
    $upload = function (array $part) use ($base): UploadedFile {
        $path = $base.'/upload-'.bin2hex(random_bytes(4));
        file_put_contents($path, base64_decode($part['base64'], true));

        return new UploadedFile($path, $part['file'], $part['type'], null, true);
    };
    // The page's write, as the browser sent it: an Inertia visit with the payload as its JSON body, or multipart (a photo) with its fields and files.
    // Each person keeps their own session row, so "Sign out other sessions" has a current one to keep.
    $sessions = [];
    $send = function (string $who, string $method, string $path, array $payload, array $cookies = []) use ($app, $people, $upload, &$sessions): array {
        Auth::guard('web')->logout();
        Auth::guard('web')->setUser($people[$who]);
        $url = 'https://kit.test'.$path;
        $files = array_map($upload, array_filter($payload, fn ($value) => is_array($value) && isset($value['base64'])));
        $fields = array_diff_key($payload, $files);
        $server = ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_REFERER' => $url, 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Macintosh) Chrome/130'];
        $request = $files === []
            ? Request::create($url, $method, server: [...$server, 'CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR))
            : Request::create($url, $method, $fields, files: $files, server: $server);
        $request->setUserResolver(fn () => $people[$who]);
        // The person's own session, by its cookie, so StartSession resumes it (and the database driver keeps its row).
        if (isset($sessions[$who])) {
            $request->cookies->set('s', $sessions[$who]);
        }
        // Cookies the browser holds, such as `tz`.
        foreach ($cookies as $name => $value) {
            $request->cookies->set($name, $value);
        }
        $app->instance('request', $request);
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
            if ($response->getStatusCode() >= 500) {
                fwrite(STDERR, get_class($error).': '.$error->getMessage().' at '.$error->getFile().':'.$error->getLine()."\n");
            }
        }
        if ($response->getStatusCode() >= 500 && ($response->exception ?? null) instanceof Throwable) {
            fwrite(STDERR, get_class($response->exception).': '.$response->exception->getMessage().' at '.$response->exception->getFile().':'.$response->exception->getLine()."\n");
        }
        Feature::flushCache();
        $store = $app['session']->driver();
        $sessions[$who] = $store->getId();
        $bag = $store->get('errors');

        return [$response->getStatusCode(), (string) $response->headers->get('Location'), $bag ? $bag->getBag('default')->toArray() : [], $response];
    };
    $redirected = fn (array $result, ?string $to = null): bool => in_array($result[0], [302, 303], true) && $result[2] === [] && ($to === null || $result[1] === $to);
    $describe = fn (array $result): string => ' (got '.$result[0].' '.$result[1].' '.json_encode($result[2]).')';
    $fresh = fn (string $who): HttpUser => HttpUser::query()->findOrFail($people[$who]->id);

    // Account › Profile: the name and email address (Fortify's update, the kit's UpdateProfile).
    $result = $send('robin', 'PUT', '/user/profile-information', $fixture('profile'));
    httpCheck($redirected($result), 'Profile: the recorded payload saves, redirecting back with no errors'.$describe($result));
    httpCheck($fresh('robin')->name === 'Robin Ashby' && $fresh('robin')->email === 'robin.ashby@example.test', 'Profile: the name and email address are stored');

    // Account › Profile's Date & time: the person's time zone (saved and confirmed, as the welcome step confirms it) and their own 12h or 24h in user_state,
    // or `workspace` to follow the workspace's again; the page then shows both.
    $clockRow = fn (string $who): ?string => DB::table('user_state')->where(['user_id' => $people[$who]->id, 'workspace_id' => 0, 'key' => 'clock'])->value('value');
    $zoneRow = fn (string $who): ?string => DB::table('user_state')->where(['user_id' => $people[$who]->id, 'workspace_id' => 0, 'key' => 'timezone'])->value('value');
    // The browser's zone is in the `tz` cookie, which the viewer's zone reads first: before the save Robin's pages are in London.
    $shownZone = fn (array $cookies): mixed => json_decode((string) $send('robin', 'GET', '/me/profile', [], $cookies)[3]->getContent(), true)['props']['kitTimezone'] ?? null;
    httpCheck($shownZone(['tz' => 'Europe/London']) === 'Europe/London', 'Profile Date & time: before the save, Robin\'s pages show the browser\'s zone from the tz cookie (Europe/London)');
    $result = $send('robin', 'PUT', '/me/profile/clock', $fixture('profile-clock'), ['tz' => 'Europe/London']);
    $tz = collect($result[3]->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === 'tz');
    httpCheck($tz !== null && $tz->getValue() === 'Europe/Amsterdam' && ! $tz->isHttpOnly() && $tz->getPath() === '/' && strtolower((string) $tz->getSameSite()) === 'lax' && $tz->getExpiresTime() > time() + 364 * 86400, 'Profile Date & time: the save sets the tz cookie to the saved zone (Europe/Amsterdam), unencrypted and readable by the page\'s script, path /, SameSite=Lax, for a year, as syncTimezoneCookie() writes it'.json_encode($tz?->getValue()));
    httpCheck($shownZone(['tz' => $tz?->getValue()]) === 'Europe/Amsterdam', 'Profile Date & time: the next page, with the cookie the save set, shows dates and times in the saved zone (Europe/Amsterdam)');
    httpCheck($redirected($result) && $clockRow('robin') === '24h' && $zoneRow('robin') === 'Europe/Amsterdam' && $clockRow('sam') === null && $zoneRow('sam') === null, 'Profile Date & time: the recorded payload saves Robin\'s time zone and 24h to user_state, redirecting back with no errors, and no one else\'s'.$describe($result));
    httpCheck(! Onboarding::pending($people['robin']->id, 'timezone'), 'Profile Date & time: the saved time zone counts as confirmed, so the welcome flow does not ask again');
    $page = json_decode((string) $send('robin', 'GET', '/me/profile', [])[3]->getContent(), true);
    httpCheck(($page['props']['clock'] ?? null) === '24h' && ($page['props']['timezone'] ?? null) === 'Europe/Amsterdam' && ($page['props']['clock_url'] ?? null) === '/me/profile/clock' && Clock::for($people['robin']) === '24h', 'Profile Date & time: the page shows Robin\'s time zone and 24h, and Clock::for(Robin) is 24h'.json_encode([$page['props']['timezone'] ?? null, $page['props']['clock'] ?? null]));
    // One refused request for both fields: every throttled route counts against the same per-person limit, which Security's later steps need.
    $result = $send('robin', 'PUT', '/me/profile/clock', ['timezone' => 'Mars/Olympus', 'clock' => 'auto']);
    httpCheck(isset($result[2]['clock'], $result[2]['timezone']) && $clockRow('robin') === '24h' && $zoneRow('robin') === 'Europe/Amsterdam', 'Profile Date & time: an unknown time zone and a clock other than workspace, 12h or 24h (auto) are each refused on their field, and neither saved value changes'.$describe($result));
    $result = $send('robin', 'PUT', '/me/profile/clock', ['clock' => 'workspace']);
    httpCheck(collect($result[3]->headers->getCookies())->first(fn ($cookie): bool => $cookie->getName() === 'tz') === null, 'Profile Date & time: a save without a time zone leaves the tz cookie alone');
    $page = json_decode((string) $send('robin', 'GET', '/me/profile', [])[3]->getContent(), true);
    httpCheck($redirected($result) && $clockRow('robin') === null && $zoneRow('robin') === 'Europe/Amsterdam' && ($page['props']['clock'] ?? null) === 'workspace' && Clock::preference($people['robin']) === 'auto', 'Profile Date & time: `workspace` forgets Robin\'s own clock (Use workspace setting, preference auto again); a save without a time zone keeps the saved one'.$describe($result));

    // Account › Profile's photo: the recorded file, multipart, as StoreAvatar takes it.
    $result = $send('robin', 'POST', '/me/avatar', $fixture('avatar'));
    httpCheck($redirected($result), 'Profile photo: the recorded upload saves, redirecting back with no errors'.$describe($result));
    httpCheck(DB::table('media')->where('model_id', $people['robin']->id)->where('collection_name', 'avatar')->count() === 1, 'Profile photo: the photo is stored as the avatar');

    // Account › Password (Fortify's update, the kit's UpdatePassword).
    $result = $send('robin', 'PUT', '/user/password', $fixture('password'));
    httpCheck($redirected($result), 'Password: the recorded payload saves, redirecting back with no errors'.$describe($result));
    httpCheck(Hash::check('a fresh long passphrase 42', (string) $fresh('robin')->password), 'Password: the new password is stored');
    $people['robin']->password = $fresh('robin')->password;
    DB::table('users')->where('id', $people['robin']->id)->update(['password' => Hash::make($password)]);
    $people['robin']->refresh();

    // Security › two-factor: on (the password), confirmed (the password and the app's code), recovery codes regenerated, then off.
    $result = $send('robin', 'POST', '/me/security/two-factor', $fixture('two-factor-enable'));
    httpCheck($redirected($result), 'Two-factor, Turn on: the recorded payload saves, redirecting back with no errors'.$describe($result));
    $people['robin']->refresh();
    httpCheck($people['robin']->two_factor_secret !== null && $people['robin']->two_factor_confirmed_at === null, 'Two-factor, Turn on: a secret is stored, waiting for a code');
    $confirm = $fixture('two-factor-confirm');
    httpCheck(array_keys($confirm) === ['password', 'code'], 'Two-factor, Confirm: the page posts the password and the code');
    // The one server-issued value: the app's code for the stored secret, typed as the person did (with a space), in place of the recorded one.
    $code = app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($people['robin']->two_factor_secret));
    $result = $send('robin', 'PUT', '/me/security/two-factor', ['code' => substr($code, 0, 3).' '.substr($code, 3)] + $confirm);
    httpCheck($redirected($result), 'Two-factor, Confirm: the recorded payload, with the current code, confirms it'.$describe($result));
    $people['robin']->refresh();
    $codes = $people['robin']->recoveryCodes();
    httpCheck($people['robin']->two_factor_confirmed_at !== null && count($codes) === 8, 'Two-factor, Confirm: it is on, with eight recovery codes');
    $result = $send('robin', 'POST', '/me/security/recovery-codes', $fixture('recovery-codes'));
    httpCheck($redirected($result), 'Recovery codes: the recorded payload regenerates them, redirecting back with no errors'.$describe($result));
    $people['robin']->refresh();
    httpCheck(count($people['robin']->recoveryCodes()) === 8 && array_intersect($codes, $people['robin']->recoveryCodes()) === [], 'Recovery codes: a new set replaces the old one');
    $result = $send('robin', 'DELETE', '/me/security/two-factor', $fixture('two-factor-disable'));
    httpCheck($redirected($result), 'Two-factor, Turn off: the recorded payload turns it off, redirecting back with no errors'.$describe($result));
    $people['robin']->refresh();
    httpCheck($people['robin']->two_factor_secret === null && $people['robin']->two_factor_confirmed_at === null, 'Two-factor, Turn off: the secret is gone');

    // Security › passkeys: renamed and removed (the kit's PasskeysController); adding one is laravel/passkeys' ceremony.
    $passkey = (int) DB::table('passkeys')->insertGetId(['user_id' => $people['robin']->id, 'name' => 'Phone passkey', 'credential_id' => bin2hex(random_bytes(8)), 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $result = $send('robin', 'PATCH', '/me/security/passkeys/'.$passkey, $fixture('passkey-rename'));
    httpCheck($redirected($result), 'Passkeys, Rename: the recorded payload saves, redirecting back with no errors'.$describe($result));
    httpCheck(DB::table('passkeys')->where('id', $passkey)->value('name') === 'Work phone', 'Passkeys, Rename: the new name is stored');
    $result = $send('robin', 'DELETE', '/me/security/passkeys/'.$passkey, $fixture('passkey-remove'));
    httpCheck($redirected($result), 'Passkeys, Remove: the recorded payload removes it, redirecting back with no errors'.$describe($result));
    httpCheck(DB::table('passkeys')->where('id', $passkey)->doesntExist(), 'Passkeys, Remove: the passkey is gone');
    // Fortify guards passkey registration with password.confirm (fortify-options.passkeys.confirmPassword, on by default), and the Security page never
    // asks for it: without a recent confirmation the options and the store answer 423. Confirmed here first, through Fortify's own route.
    // Fortify 1.45 throttles the confirm POST (6 a minute, keyed by the person like every numeric throttle), and the requests above use them up: a fresh limiter.
    $app['cache']->store()->flush();
    $result = $send('robin', 'POST', '/user/confirm-password', ['password' => $password]);
    httpCheck(in_array($result[0], [201, 302, 303], true) && $result[2] === [], 'Passkeys, Add: the password is confirmed through Fortify first'.$describe($result));
    $add = $fixture('passkey-add');
    httpCheck(array_keys($add) === ['name', 'credential'] && array_keys($add['credential']) === ['id', 'rawId', 'type', 'response'] && array_keys($add['credential']['response']) === ['clientDataJSON', 'attestationObject'], 'Passkeys, Add: the page posts the name and the browser\'s credential, as laravel/passkeys reads them');
    [$status, $location, $errors] = $send('robin', 'POST', '/user/passkeys', $add);
    $shape = array_filter(array_keys($errors), fn (string $field): bool => $field === 'name' || ($field !== 'credential' && str_starts_with($field, 'credential')));
    httpCheck($status === 302 && $errors === ['credential' => ['Invalid credential format.']] && $shape === [] && DB::table('passkeys')->where('user_id', $people['robin']->id)->doesntExist(), 'Passkeys, Add: the recorded payload reaches the store with every field it validates, and only the ceremony refuses it: a redirect back with the credential\'s "Invalid credential format." alone (a stubbed attestation), nothing stored; never a 5xx or any other refusal ('.$status.' '.json_encode($errors).')');

    // Security › Signed-in devices: another session of Robin's, on another device, ended; this one kept.
    DB::table('sessions')->insert(['id' => str_repeat('o', 40), 'user_id' => $people['robin']->id, 'ip_address' => '198.51.100.7', 'user_agent' => 'Safari on iOS', 'payload' => base64_encode(serialize([])), 'last_activity' => now()->getTimestamp()]);
    $result = $send('robin', 'DELETE', '/me/security/sessions', $fixture('sessions-sign-out'));
    httpCheck($redirected($result), 'Signed-in devices: the recorded payload signs the others out, redirecting back with no errors'.$describe($result));
    httpCheck(DB::table('sessions')->where('id', str_repeat('o', 40))->doesntExist() && DB::table('sessions')->where('id', $sessions['robin'])->exists(), 'Signed-in devices: the other session is ended, this one kept');

    // Security › Signed-in devices, one device: another of Sam's devices (Sam: every throttled route counts against one per-person limit, which Robin's steps above used) (its row as the sign-in writes it) signed out with the recorded payload.
    $phone = 'phone-session-'.bin2hex(random_bytes(8));
    $device = SignedInDevices::track(Request::create('https://kit.test/login', 'POST', server: ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) Version/18.1 Mobile/15E148 Safari/604.1']), $phone, $people['sam']->id, false);
    $page = json_decode((string) $send('sam', 'GET', '/me/security', [])[3]->getContent(), true);
    $item = collect($page['props']['sessions']['items'] ?? [])->firstWhere('id', $device);
    // The 0.22 scaffolded page reads `supported` and each item's agent, ip, last_active and current: still there, with the same types, so it renders unchanged.
    httpCheck(($page['props']['sessions']['supported'] ?? null) === true && $item !== null && $item['agent'] === 'Safari on iOS' && $item['ip'] === '198.51.100.0/24' && is_string($item['last_active']) && $item['current'] === false && $item['url'] === 'https://kit.test/me/security/devices/'.$device, 'Signed-in devices: on the database driver the page lists the other device with the keys the old page reads (agent, ip, last_active, current) and its sign-out url'.json_encode($item));
    $result = $send('sam', 'DELETE', '/me/security/devices/'.$device, $fixture('device-sign-out'));
    httpCheck($redirected($result), 'Signed-in devices, one device: the recorded payload signs it out, redirecting back with no errors'.$describe($result));
    httpCheck(DB::table('signed_in_devices')->where('id', $device)->whereNotNull('user_id')->doesntExist() && DB::table('kit_security_events')->where('user_id', $people['sam']->id)->where('type', 'device_signed_out')->exists(), 'Signed-in devices, one device: its row is retired (no longer the person\'s) and the security log records it');

    // The welcome flow: the timezone saved as it changes, then confirmed; then the photo step's upload.
    $result = $send('sam', 'PUT', '/welcome/timezone', $fixture('welcome-timezone-save'));
    httpCheck($redirected($result), 'Welcome, timezone: the recorded change saves, redirecting back with no errors'.$describe($result));
    httpCheck(Onboarding::value($people['sam']->id, 'timezone') === 'Europe/Amsterdam' && Onboarding::pending($people['sam']->id, 'timezone'), 'Welcome, timezone: the zone is saved, not yet confirmed');
    $result = $send('sam', 'POST', '/welcome/timezone', $fixture('welcome-timezone'));
    httpCheck($redirected($result, 'https://kit.test/welcome'), 'Welcome, timezone: Continue confirms it and moves on to /welcome'.$describe($result));
    httpCheck(! Onboarding::pending($people['sam']->id, 'timezone') && Onboarding::next($people['sam']->id)['id'] === 'photo', 'Welcome, timezone: confirmed, and the photo step is next');
    $result = $send('sam', 'POST', '/welcome/photo', $fixture('welcome-photo'));
    httpCheck($redirected($result, 'https://kit.test/welcome'), 'Welcome, photo: the recorded upload saves and moves on to /welcome'.$describe($result));
    httpCheck(DB::table('media')->where('model_id', $people['sam']->id)->where('collection_name', 'avatar')->count() === 1 && Onboarding::next($people['sam']->id) === null, 'Welcome, photo: the photo is stored and the flow is done');

    // The notes wall, as a member of Acme: add, then edit and delete notes at the versions the fixtures were recorded against.
    $notes = fn (): Builder => DB::table('kit_notes')->where('workspace_id', $workspace->id);
    $result = $send('casey', 'POST', '/@acme/notes', $fixture('note-create'));
    httpCheck($redirected($result), 'Notes, add: the recorded payload saves, redirecting back with no errors'.$describe($result));
    $added = $notes()->latest('id')->first();
    httpCheck($added !== null && $added->body === 'Order more seed trays' && $added->colour === 'blue' && (bool) $added->pinned === true && (int) $added->author_id === $people['casey']->id, 'Notes, add: the body, colour and pin are stored');
    $result = $send('casey', 'POST', '/@acme/notes', $fixture('note-create'));
    httpCheck($redirected($result) && $notes()->count() === 1, 'Notes, add: the same intent key posted again does not add a second note');
    // The edit fixture was recorded on a note at version 3, the delete fixture on one at version 2.
    $edited = (int) $notes()->insertGetId(['workspace_id' => $workspace->id, 'author_id' => $people['casey']->id, 'body' => 'Call the supplier', 'colour' => 'yellow', 'pinned' => false, 'version' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $result = $send('casey', 'PUT', '/@acme/notes/'.$edited, $fixture('note-update'));
    httpCheck($redirected($result), 'Notes, edit: the recorded payload saves, redirecting back with no errors'.$describe($result));
    $row = $notes()->where('id', $edited)->first();
    httpCheck($row->body === 'Call the supplier on Monday' && $row->colour === 'green' && (int) $row->version === 4, 'Notes, edit: the new body and colour are stored and the version moves on');
    $deleted = (int) $notes()->insertGetId(['workspace_id' => $workspace->id, 'author_id' => $people['casey']->id, 'body' => 'Water the seedlings', 'colour' => 'pink', 'pinned' => false, 'version' => 2, 'created_at' => now(), 'updated_at' => now()]);
    $result = $send('casey', 'DELETE', '/@acme/notes/'.$deleted, $fixture('note-delete'));
    httpCheck($redirected($result), 'Notes, delete: the recorded payload deletes it, redirecting back with no errors'.$describe($result));
    httpCheck($notes()->where('id', $deleted)->whereNull('deleted_at')->doesntExist(), 'Notes, delete: the note is gone from the wall');

    // A stale page (StalePage): one browser, so one session cookie for every tab. Each page's writes send back the ids its `pageSession` share names, as the kit's
    // client does (X-Page-User, X-Page-Workspace). A page drawn for another person or workspace than the session now has is refused 409 and nothing
    // is written; without the check, each of these saved into the other workspace or as the other person. `$legacy` sends ids under the names a tab
    // from before 0.187 sends (X-Kit-Page-User, X-Kit-Page-Workspace), still honoured for one release, the new names winning when both come.
    $jar = null;
    $tab = function (HttpUser $as, string $method, string $path, array $payload = [], ?array $drawn = null, bool $json = false, ?array $legacy = null) use ($app, &$jar): array {
        Auth::guard('web')->logout();
        Auth::guard('web')->setUser($as);
        $url = 'https://kit.test'.$path;
        $server = $json ? ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'] : ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_REFERER' => $url, 'CONTENT_TYPE' => 'application/json'];
        foreach ([[$drawn, 'HTTP_X_PAGE_'], [$legacy, 'HTTP_X_KIT_PAGE_']] as [$ids, $prefix]) {
            foreach (['user' => 'USER', 'workspace' => 'WORKSPACE'] as $key => $name) {
                if (($ids[$key] ?? null) !== null) {
                    $server[$prefix.$name] = (string) $ids[$key];
                }
            }
        }
        $request = Request::create($url, $method, server: $server, content: $method === 'GET' ? null : json_encode($payload, JSON_THROW_ON_ERROR));
        $request->setUserResolver(fn () => $as);
        if ($jar !== null) {
            $request->cookies->set('s', $jar);
        }
        $app->instance('request', $request);
        $app['session']->driver()->forget('errors');
        try {
            $response = $app['router']->dispatch($request);
        } catch (Throwable $error) {
            $response = $app->make(ExceptionHandler::class)->render($request, $error);
        }
        Feature::flushCache();
        $jar = $app['session']->driver()->getId();

        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true) ?? [], $app['session']->driver()->get('kit.workspace')];
    };
    $space = function (string $slug, HttpUser ...$admins) use ($registry): Workspace {
        $created = Workspace::create(['name' => ucfirst($slug), 'slug' => $slug]);
        $created->execute(function () use ($registry, $created): void {
            foreach ($registry->provisioners() as $provision) {
                $provision($created);
            }
        });
        foreach ($admins as $admin) {
            ConciergeModels::membership()::query()->create(['workspace_id' => $created->id, 'user_id' => $admin->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
            app(Concierge::class)->context()->run($created, fn () => $admin->assignRole('admin'), [$admin]);
        }

        return $created;
    };
    $join = function (HttpUser $who, Workspace $in): void {
        ConciergeModels::membership()::query()->create(['workspace_id' => $in->id, 'user_id' => $who->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        app(Concierge::class)->context()->run($in, fn () => $who->assignRole('admin'), [$who]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    };
    $person = fn (string $name): HttpUser => HttpUser::create(['name' => $name, 'email' => strtolower($name).'@example.test', 'email_verified_at' => now(), 'password' => Hash::make($password)]);
    $named = fn (Workspace $in): string => (string) Workspace::query()->whereKey($in->id)->value('name');
    $general = fn (string $name, string $intent): array => ['expected_version' => '1', 'intent_key' => $intent, 'display_name' => $name, 'timezone' => 'Europe/Amsterdam'];
    $refused = fn (array $result, string $code): bool => $result[0] === 409 && ($result[1]['component'] ?? null) === 'Workspace/Error/Page' && ($result[1]['props']['status'] ?? null) === 409 && ($result[1]['props']['code'] ?? null) === $code && is_string($result[1]['props']['message'] ?? null);
    $got = fn (array $result): string => ' (got '.$result[0].' '.json_encode([$result[1]['component'] ?? null, $result[1]['props']['code'] ?? $result[1]['code'] ?? null]).')';

    // The workspace switch. Solo has one workspace, so tab 1's General page is the short form, and its Save goes to /settings/general.
    $solo = $person('Solo');
    $alpha = $space('alpha', $solo);
    $bravo = $space('bravo');
    [$status, $page, $current] = $tab($solo, 'GET', '/settings/general');
    $drawnAlpha = $page['props']['pageSession'] ?? null;
    httpCheck(($page['props']['kitSession'] ?? null) === ['user' => $solo->id, 'workspace' => $alpha->id], 'stale page: the deprecated `kitSession` share names the same person and workspace, for a tab still on 0.186\'s client'.json_encode($page['props']['kitSession'] ?? null));
    httpCheck($status === 200 && $drawnAlpha === ['user' => $solo->id, 'workspace' => $alpha->id, 'path' => '/session'] && $current === $alpha->id && ($page['props']['save']['url'] ?? null) === '/settings/general', 'stale page: Solo\'s short-form General page saves to /settings/general and shares `pageSession` { user, workspace, path } for Solo and alpha'.json_encode([$drawnAlpha, $page['props']['save'] ?? null]));
    // Tab 2: Solo joins bravo and opens it; the session's workspace is bravo now.
    $join($solo, $bravo);
    [, $page, $current] = $tab($solo, 'GET', '/@bravo/settings/general');
    $drawnBravo = $page['props']['pageSession'] ?? null;
    httpCheck($current === $bravo->id && $drawnBravo === ['user' => $solo->id, 'workspace' => $bravo->id, 'path' => '/session'], 'stale page: tab 2 opens /@bravo, and the session\'s workspace is bravo');
    $result = $tab($solo, 'PUT', '/settings/general', $general('Alpha Renamed', 'stale-alpha'), $drawnAlpha);
    httpCheck($refused($result, 'workspace_changed') && $named($bravo) === 'Bravo' && $named($alpha) === 'Alpha' && $result[2] === $bravo->id, 'stale page: tab 1\'s alpha form saved to /settings/general is refused 409 workspace_changed, the error page with its code; neither workspace changes and the session stays on bravo'.$got($result));
    // A JSON caller gets exactly tests/fixtures/stale-page-409.json, the bodies tests/js/submit-form.test.mjs feeds useSubmitForm.
    $contract = json_decode((string) file_get_contents(dirname(__DIR__).'/tests/fixtures/stale-page-409.json'), true, flags: JSON_THROW_ON_ERROR);
    $result = $tab($solo, 'PUT', '/settings/general', $general('Alpha Renamed', 'stale-alpha-json'), $drawnAlpha, true);
    httpCheck([$result[0], $result[1]] === [$contract['workspace_changed']['status'], $contract['workspace_changed']['body']] && $named($bravo) === 'Bravo', 'stale page: as JSON, the refusal is exactly the 409 { message, code: workspace_changed } in tests/fixtures/stale-page-409.json'.$got($result));
    // The names before 0.187: alpha's ids sent only as X-Kit-Page-Workspace (a tab opened before the upgrade) are refused the same way.
    $result = $tab($solo, 'PUT', '/settings/general', $general('Alpha Renamed', 'stale-alpha-legacy'), legacy: $drawnAlpha);
    httpCheck($refused($result, 'workspace_changed') && $named($bravo) === 'Bravo' && $named($alpha) === 'Alpha', 'stale page: alpha\'s ids sent under the old X-Kit-Page-* names are still refused 409 workspace_changed; neither workspace changes'.$got($result));
    // Both names: the new one is read. Stale under X-Page-*, fresh under X-Kit-Page-*, is refused...
    $result = $tab($solo, 'PUT', '/settings/general', $general('Alpha Renamed', 'stale-alpha-both'), $drawnAlpha, legacy: $drawnBravo);
    httpCheck($refused($result, 'workspace_changed') && $named($bravo) === 'Bravo', 'stale page: alpha\'s ids under X-Page-* with bravo\'s under X-Kit-Page-* are refused: the new names win'.$got($result));
    // ...and tab 2's own ids under X-Page-*, with stale ones under X-Kit-Page-*, save.
    $result = $tab($solo, 'PUT', '/settings/general', $general('Bravo Renamed', 'fresh-bravo'), $drawnBravo, legacy: $drawnAlpha);
    httpCheck(in_array($result[0], [302, 303], true) && $named($bravo) === 'Bravo Renamed', 'stale page: tab 2\'s own bravo page, with its own ids (and stale ones under the old names), saves'.$got($result));
    $result = $tab($solo, 'PUT', '/settings/general', ['expected_version' => '2', 'intent_key' => 'no-header', 'display_name' => 'Bravo Again', 'timezone' => 'Europe/Amsterdam']);
    httpCheck(in_array($result[0], [302, 303], true) && $named($bravo) === 'Bravo Again', 'stale page: a write without the headers (an app\'s own fetch, an older page) is not checked: the accepted fail-open'.$got($result));

    // A short-form write whose workspace no longer resolves (two workspaces, none remembered: a fresh session) is the page's 409, not a redirect to the
    // chooser that would swap the page and lose the form. Without the header it still goes to the chooser.
    $lee = $person('Lee');
    $lima = $space('lima', $lee);
    $space('mike', $lee);
    $jar = null;
    $result = $tab($lee, 'PUT', '/settings/general', $general('Lima Renamed', 'unresolved'), ['user' => $lee->id, 'workspace' => $lima->id]);
    httpCheck($refused($result, 'workspace_changed') && $named($lima) === 'Lima', 'stale page: a short-form write from lima\'s page, in a session that resolves no workspace, is refused 409 workspace_changed'.$got($result));
    $jar = null;
    $result = $tab($lee, 'PUT', '/settings/general', $general('Lima Renamed', 'unresolved-plain'));
    httpCheck(in_array($result[0], [302, 303], true) && $named($lima) === 'Lima', 'stale page: the same write without the header still goes to the chooser'.$got($result));

    // GET /session?as=&in= (a kit form's check after a 419): signed_in only for the page's person in the page's workspace, as the session would
    // resolve a short-form page (the remembered workspace, else the person's only one). workspace_matches is false only for that person somewhere else.
    $asks = function (array $query, array $cookies = []) use ($app): array {
        Auth::forgetGuards();
        // No session cookie is a fresh session: the store keeps no attributes from the last request.
        if (! isset($cookies['s'])) {
            $app['session']->driver()->flush();
        }
        $request = Request::create('https://kit.test/session?'.http_build_query($query), 'GET', cookies: $cookies, server: ['HTTP_ACCEPT' => 'application/json']);
        $app->instance('request', $request);
        $body = json_decode((string) $app['router']->dispatch($request)->getContent(), true);

        return [$body, Auth::guard('web')->id()];
    };
    $both = fn (bool $signedIn, bool $matches): array => ['signed_in' => $signedIn, 'workspace_matches' => $matches, 'guest' => false];
    Auth::forgetGuards();
    $solo->forceFill(['remember_token' => str_repeat('s', 60)])->save();
    $remember = [Auth::guard('web')->getRecallerName() => $solo->id.'|'.str_repeat('s', 60).'|'.$solo->password];
    [$here] = $asks(['as' => $solo->id, 'in' => $bravo->id], ['s' => $jar, ...$remember]);
    [$there] = $asks(['as' => $solo->id, 'in' => $alpha->id], ['s' => $jar, ...$remember]);
    [$personal] = $asks(['as' => $solo->id], ['s' => $jar, ...$remember]);
    [$other] = $asks(['as' => $person('Otto')->id, 'in' => $alpha->id], ['s' => $jar, ...$remember]);
    httpCheck($here === $both(true, true) && $there === $both(false, false) && $personal === $both(true, true) && $other === $both(false, true), 'session check: in bravo\'s session, Solo asked in bravo is signed in; in alpha, not (workspace_matches false: switched, never retried); with no `in` (a personal page), signed in; asked as someone else, signed out with workspace_matches true'.json_encode([$here, $there, $personal, $other]));
    // A remember-me cookie that restarts the session (no session cookie) leaves no remembered workspace. Solo has two, so there is no fallback; Remy had two,
    // left one, and falls back to the other. Neither page's workspace is the session's: never retried there.
    [$restarted, $who] = $asks(['as' => $solo->id, 'in' => $alpha->id], $remember);
    httpCheck($restarted === $both(false, false) && $who === $solo->id, 'session check: after a remember-me restart (Solo signed back in, nothing remembered, two workspaces), a page drawn for alpha gets workspace_matches false'.json_encode($restarted));
    $remy = $person('Remy');
    $delta = $space('delta', $remy);
    $echo = $space('echo', $remy);
    ConciergeModels::membership()::query()->where(['workspace_id' => $echo->id, 'user_id' => $remy->id])->delete();
    $remy->forceFill(['remember_token' => str_repeat('m', 60)])->save();
    $rememberRemy = [Auth::guard('web')->getRecallerName() => $remy->id.'|'.str_repeat('m', 60).'|'.$remy->password];
    [$fallback, $who] = $asks(['as' => $remy->id, 'in' => $echo->id], $rememberRemy);
    [$fallbackHere] = $asks(['as' => $remy->id, 'in' => $delta->id], $rememberRemy);
    httpCheck($fallback === $both(false, false) && $who === $remy->id && $fallbackHere === $both(true, true), 'session check: after a remember-me restart that falls back to Remy\'s only workspace (delta), a page drawn for echo gets workspace_matches false, and one drawn for delta is signed in'.json_encode([$fallback, $fallbackHere]));
    Auth::forgetGuards();

    // The sign-in swap. Pat's page is drawn; Pat signs out and Quinn signs in in another tab (a new session in the same cookie); Pat's tab saves.
    $pat = $person('Pat');
    $quinn = $person('Quinn');
    $papa = $space('papa', $pat);
    $quebec = $space('quebec', $quinn);
    $jar = null;
    [, $page] = $tab($pat, 'GET', '/settings/general');
    $drawnPat = $page['props']['pageSession'] ?? null;
    [, $page] = $tab($pat, 'GET', '/@papa/settings/general');
    $drawnPatFull = $page['props']['pageSession'] ?? null;
    httpCheck($drawnPat === ['user' => $pat->id, 'workspace' => $papa->id, 'path' => '/session'] && $drawnPatFull === $drawnPat, 'stale page: Pat\'s General page, short and full form, is drawn for Pat and papa');
    $jar = null;
    $tab($quinn, 'GET', '/@quebec/settings/general');
    $result = $tab($quinn, 'PUT', '/settings/general', $general('Papa Renamed', 'swap-short'), $drawnPat);
    httpCheck($refused($result, 'session_changed') && $named($quebec) === 'Quebec' && $named($papa) === 'Papa', 'stale page: Pat\'s short-form form, sent with Quinn signed in, is refused 409 session_changed; Quinn\'s workspace is untouched'.$got($result));
    $result = $tab($quinn, 'PUT', '/settings/general', $general('Papa Renamed', 'swap-short-legacy'), legacy: $drawnPat);
    httpCheck($refused($result, 'session_changed') && $named($quebec) === 'Quebec', 'stale page: Pat\'s ids sent only under the old X-Kit-Page-User name are still refused 409 session_changed'.$got($result));
    // An empty X-Page-User says nothing, so the old name is read: Pat's stale id under X-Kit-Page-User is still refused, never let through by the empty new one.
    $result = $tab($quinn, 'PUT', '/settings/general', $general('Papa Renamed', 'swap-short-empty'), ['user' => '', 'workspace' => null], legacy: ['user' => $pat->id, 'workspace' => null]);
    httpCheck($refused($result, 'session_changed') && $named($quebec) === 'Quebec' && $named($papa) === 'Papa', 'stale page: an empty X-Page-User with Pat\'s stale id under X-Kit-Page-User is refused 409 session_changed'.$got($result));
    $join($quinn, $papa);
    $result = $tab($quinn, 'PUT', '/@papa/settings/general', $general('Papa Full', 'swap-full'), $drawnPatFull);
    httpCheck($refused($result, 'session_changed') && $named($papa) === 'Papa', 'stale page: Pat\'s full-form form, with Quinn now a member of papa, is refused 409 session_changed too: never saved as Quinn'.$got($result));
    [, $page] = $tab($quinn, 'GET', '/@papa/settings/general');
    $result = $tab($quinn, 'PUT', '/@papa/settings/general', $general('Papa by Quinn', 'quinn-own'), $page['props']['pageSession'] ?? null);
    httpCheck(in_array($result[0], [302, 303], true) && $named($papa) === 'Papa by Quinn', 'stale page: Quinn\'s own page of papa saves'.$got($result));

    // The welcome workspace-timezone step is about the session's welcome workspace, which every dashboard visit moves. Wendy owns west and wharf: west's
    // step is open in tab 1, wharf's dashboard opens in tab 2, then tab 1 saves. The app's timezone setter records which workspace each write lands in.
    $zones = [];
    $registry->workspaceTimezoneUsing(fn (): ?string => $zones[Workspace::current()?->id] ?? null, function (int $user, string $value) use (&$zones): void {
        $zones[Workspace::current()?->id] = $value;
    });
    $wendy = $person('Wendy');
    $owned = function (string $slug) use ($space, $wendy): Workspace {
        $created = $space($slug);
        $membership = ConciergeModels::membership()::query()->create(['workspace_id' => $created->id, 'user_id' => $wendy->id, 'status' => MembershipStatus::Active, 'joined_at' => now()]);
        ConciergeModels::ownership()::query()->create(['workspace_id' => $created->id, 'membership_id' => $membership->id]);
        app(Concierge::class)->context()->run($created, fn () => $wendy->assignRole('owner'), [$wendy]);

        return $created;
    };
    $west = $owned('west');
    $wharf = $owned('wharf');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $jar = null;
    $tab($wendy, 'GET', '/@west');
    [$status, $page] = $tab($wendy, 'GET', '/welcome/workspace-timezone');
    $drawnWest = $page['props']['pageSession'] ?? null;
    httpCheck($status === 200 && $drawnWest === ['user' => $wendy->id, 'workspace' => $west->id, 'path' => '/session'], 'welcome: after west\'s dashboard, the workspace-timezone step is drawn for west (the `pageSession` share names it)'.json_encode([$status, $drawnWest]));
    [, $page] = $tab($wendy, 'GET', '/welcome/timezone');
    httpCheck(($page['props']['pageSession'] ?? null) === ['user' => $wendy->id, 'workspace' => null, 'path' => '/session'], 'welcome: the person\'s own timezone step names no workspace');
    $tab($wendy, 'GET', '/@wharf');
    foreach (['PUT /welcome/workspace-timezone' => ['timezone' => 'Europe/Paris'], 'POST /welcome/workspace-timezone' => ['timezone' => 'Europe/Paris'], 'POST /welcome/workspace-timezone/skip' => []] as $call => $payload) {
        [$method, $path] = explode(' ', $call);
        $result = $tab($wendy, $method, $path, $payload, $drawnWest);
        httpCheck($refused($result, 'workspace_changed') && $zones === [] && DB::table('user_state')->where('key', 'workspace.timezone.confirmed')->whereIn('workspace_id', [$west->id, $wharf->id])->doesntExist() && ! DB::table('user_state')->where(['user_id' => $wendy->id, 'key' => 'onboarding.skipped.workspace-timezone'])->exists(), 'welcome: west\'s step, '.$call.' after wharf\'s dashboard opened in another tab, is refused 409 workspace_changed, and wharf\'s timezone is untouched'.$got($result));
    }
    [, $page] = $tab($wendy, 'GET', '/welcome/workspace-timezone');
    $result = $tab($wendy, 'PUT', '/welcome/workspace-timezone', ['timezone' => 'Europe/Paris'], $page['props']['pageSession'] ?? null);
    httpCheck(in_array($result[0], [302, 303], true) && $zones === [$wharf->id => 'Europe/Paris'], 'welcome: the step drawn for wharf saves into wharf'.$got($result).json_encode($zones));
    $result = $tab($wendy, 'PUT', '/welcome/timezone', ['timezone' => 'Europe/Lisbon'], $drawnWest);
    httpCheck(in_array($result[0], [302, 303], true), 'welcome: the person\'s own timezone step is not about a workspace, so a header naming another one is not refused'.$got($result));

    // The same swap on Robin's own pages: Profile and its Date & time land on no one.
    $jar = null;
    [, $page] = $tab($people['robin'], 'GET', '/me/profile');
    $drawnRobin = $page['props']['pageSession'] ?? null;
    httpCheck($drawnRobin === ['user' => $people['robin']->id, 'workspace' => null, 'path' => '/session'], 'stale page: a personal page shares `pageSession` with no workspace'.json_encode($drawnRobin));
    $jar = null;
    $tab($people['sam'], 'GET', '/me/profile');
    $samBefore = [$fresh('sam')->name, $fresh('sam')->email, $clockRow('sam')];
    $result = $tab($people['sam'], 'PUT', '/user/profile-information', ['name' => 'Robin Stale', 'email' => 'robin.stale@example.test'], $drawnRobin);
    httpCheck($refused($result, 'session_changed') && [$fresh('sam')->name, $fresh('sam')->email] === array_slice($samBefore, 0, 2), 'stale page: Robin\'s Profile form, sent with Sam signed in, is refused 409 session_changed and Sam\'s name and email stay Sam\'s'.$got($result));
    $result = $tab($people['sam'], 'PUT', '/me/profile/clock', $fixture('profile-clock'), $drawnRobin, true);
    httpCheck([$result[0], $result[1]] === [$contract['session_changed']['status'], $contract['session_changed']['body']], 'stale page: as JSON, the refusal is exactly the 409 { message, code: session_changed } in tests/fixtures/stale-page-409.json'.$got($result));
    $result = $tab($people['sam'], 'PUT', '/me/profile/clock', $fixture('profile-clock'), $drawnRobin);
    httpCheck($refused($result, 'session_changed') && $clockRow('sam') === $samBefore[2], 'stale page: Robin\'s Date & time form is refused 409 session_changed and Sam\'s clock is unchanged'.$got($result));
    // Sign out from Robin's stale tab is refused too, so it never signs Sam out, and says so: it was no save.
    $result = $tab($people['sam'], 'POST', '/logout', [], $drawnRobin);
    httpCheck($refused($result, 'session_changed') && $result[1]['props']['message'] === 'This tab belongs to another sign-in, so it didn\'t sign anyone out. Reload the page.' && Auth::guard('web')->id() === $people['sam']->id, 'stale page: Sign out from Robin\'s tab, with Sam signed in, is refused 409 session_changed with the sign-out line (not "nothing was saved"), and Sam stays signed in'.$got($result).json_encode($result[1]['props']['message'] ?? null));
    $result = $tab($people['sam'], 'POST', '/logout', [], $drawnRobin, true);
    httpCheck([$result[0], $result[1]] === [409, ['message' => 'This tab belongs to another sign-in, so it didn\'t sign anyone out. Reload the page.', 'code' => 'session_changed']], 'stale page: as JSON, the refused Sign out is the 409 { message, code: session_changed } with the sign-out line'.$got($result));
    // Signed out altogether: no one to compare, so `auth` decides, and core answers the Inertia write 419 (the kit form's expired recovery).
    $jar = null;
    Auth::guard('web')->logout();
    $request = Request::create('https://kit.test/me/profile/clock', 'PUT', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_ACCEPT' => 'text/html, application/xhtml+xml', 'CONTENT_TYPE' => 'application/json', 'HTTP_X_PAGE_USER' => (string) $people['robin']->id], content: json_encode($fixture('profile-clock')));
    $app->instance('request', $request);
    try {
        $response = $app['router']->dispatch($request);
    } catch (Throwable $error) {
        $response = $app->make(ExceptionHandler::class)->render($request, $error);
    }
    httpCheck($response->getStatusCode() === 419, 'stale page: Robin\'s page after signing out is not a 409 but auth\'s answer, a 419 for an Inertia write (got '.$response->getStatusCode().')');

    // Delete account, last: Dana owns no workspace; her password, then signed out and sent to /. The host binds its purge (this one has nothing of its own).
    $app->instance(PurgesAccountData::class, new class implements PurgesAccountData
    {
        public function purge(Model $user): void {}
    });
    $result = $send('dana', 'DELETE', '/me/delete', $fixture('account-delete'));
    httpCheck($redirected($result, 'https://kit.test'), 'Delete account: the recorded payload deletes the account, redirecting to / with no errors'.$describe($result));
    // The users table has a remember-me column, as a host's does: signing out must not save the deleted user back (logout() cycles the token and saves).
    httpCheck(HttpUser::query()->whereKey($people['dana']->id)->doesntExist() && Auth::guard('web')->guest(), 'Delete account: the account is gone, not saved back by the sign-out, and signed out');

    httpCheck(Workspace::current() === null, 'no tenant context leaks out of the checks');
    echo "Account and session form payloads on SQLite memory: the browser job's recorded payloads, router dispatch, real Fortify, passkeys, medialibrary and database sessions.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
