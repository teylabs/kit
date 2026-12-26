<?php

// session-ui's per-group route switches and the home route's name (`kit.home_name`) (`kit.routes.session-ui.<group> => false`, SessionUiRoutes) on synthetic hosts booted through the composition root, with
// a host routes/web.php of its own: synthetic SQLite memory, no network. Covers registration, names, the host's own invitation route and the boot-time refusal.
use Glhd\Gretel\Registry;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Laravel\Fortify\FortifyServiceProvider;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\SessionUi\SessionUiRoutes;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

function groupsCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}
/** A booted synthetic host (production) with every UI feature, `$routes` as its `kit.routes.session-ui`, and its own invitation route in routes/web.php; `$appConfig` joins config/app.php, `$middleware` is its withMiddleware(). */
function groupsHost(array $routes, array $config = [], string $hostRoutes = '', array $appConfig = [], ?Closure $middleware = null): Application
{
    $root = sys_get_temp_dir().'/kit-groups-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs', 'config', 'routes'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    register_shutdown_function(fn () => exec('rm -rf '.escapeshellarg($root)));
    file_put_contents($root.'/config/kit.php', '<?php return '.var_export(['features' => ['core', 'workspaces', 'access', 'settings', 'session-ui', 'workspace-ui'], 'models' => ['user' => User::class], 'routes' => ['session-ui' => $routes]] + $config, true).';');
    file_put_contents($root.'/config/database.php', "<?php return ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]];");
    file_put_contents($root.'/config/cache.php', "<?php return ['default' => 'array', 'stores' => ['array' => ['driver' => 'array']]];");
    file_put_contents($root.'/config/app.php', '<?php return '.var_export(['key' => 'base64:'.base64_encode(random_bytes(32)), 'cipher' => 'AES-256-CBC'] + $appConfig, true).';');
    file_put_contents($root.'/config/session.php', "<?php return ['driver' => 'array'];");
    // The host's own invitation flow, loaded before the kit's routes, at the kit's address and names.
    file_put_contents($root.'/routes/web.php', "<?php\nuse Illuminate\\Support\\Facades\\Route;\nRoute::get('invitations/{token}', fn (string \$token) => 'host invitation '.\$token)->name('invitations.show');\nRoute::post('invitations/{token}', fn () => 'host accept')->name('invitations.accept');\n".$hostRoutes);
    $app = Application::configure($root)->withRouting(web: $root.'/routes/web.php')->withMiddleware($middleware ?? fn ($m) => null)->withExceptions(fn ($e) => null)->withProviders([FortifyServiceProvider::class, Inertia\ServiceProvider::class, FeaturesServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();
    $app['router']->getRoutes()->refreshNameLookups();

    return $app;
}
$names = fn (Application $app): array => array_values(array_filter(array_map(fn ($route): ?string => $route->getName(), $app['router']->getRoutes()->getRoutes())));
$action = fn (Application $app, string $name): string => (string) $app['router']->getRoutes()->getByName($name)?->getActionName();
$actions = fn (Application $app): string => implode(' ', array_map(fn ($route): string => $route->getActionName(), $app['router']->getRoutes()->getRoutes()));
$matched = fn (Application $app, string $method, string $uri): string => $app['router']->getRoutes()->match(Request::create($uri, $method))->getActionName();
$token = str_repeat('a', 32);

try {
    $on = groupsHost([]);
    $groups = ['invitations.show', 'focus.welcome', 'focus.welcome.show', 'focus.welcome.skip', 'me.passkey-offer.dismiss', 'demo.login'];
    groupsCheck(array_diff($groups, $names($on)) === [], 'every group is on by default: invitations, welcome, passkey-offer and demo-login routes exist ('.implode(', ', array_diff($groups, $names($on))).')');
    groupsCheck(! in_array('me.welcome.dismiss', $names($on), true) && in_array('focus.welcome.update', $names($on), true), 'the welcome card\'s dismiss route is gone (removed in 0.17); the /welcome onboarding steps stay');
    groupsCheck(str_contains($matched($on, 'GET', '/invitations/'.$token), 'InvitationController'), 'by default the kit serves /invitations/{token} (its routes load after the host\'s), as before');

    $off = groupsHost(['invitations' => false]);
    groupsCheck(! str_contains($actions($off), 'SessionUi\\Http\\InvitationController@') && str_contains($actions($on), 'SessionUi\\Http\\InvitationController@'), 'invitations off: none of the kit\'s invitation-link routes is registered (the People and workspace invitation management stays)');
    groupsCheck($off['router']->getRoutes()->getByName('invitations.show')?->uri() === 'invitations/{token}' && str_contains($matched($off, 'POST', '/invitations/'.$token), 'Closure') && ! str_contains($matched($off, 'POST', '/invitations/'.$token), 'Invitation'), 'invitations off: the host\'s own invitations.show and accept resolve, by name and by URL');
    groupsCheck(! str_contains($actions($off), 'InvitationAccountController') && str_contains($actions($on), 'InvitationAccountController'), 'invitations off: the invitation\'s account route is gone too');
    groupsCheck(array_diff(['focus.welcome', 'focus.welcome.show', 'me.passkey-offer.dismiss', 'demo.login', 'me.profile', 'home'], $names($off)) === [], 'invitations off: welcome, passkey-offer, the demo sign-in and the other pages stay');
    groupsCheck(SessionUiRoutes::on('welcome') && ! SessionUiRoutes::on('invitations'), 'SessionUiRoutes::on reads the switches');

    $quiet = groupsHost(['welcome' => false, 'passkey-offer' => false, 'demo-login' => false]);
    groupsCheck(array_intersect(['focus.welcome', 'focus.welcome.show', 'focus.welcome.update', 'focus.welcome.store', 'focus.welcome.skip', 'me.passkey-offer.dismiss', 'demo.login'], $names($quiet)) === [], 'welcome, passkey-offer and demo-login off: their routes and names are absent');
    groupsCheck(str_contains($action($quiet, 'invitations.show'), 'InvitationController'), 'with the other groups off, the kit\'s invitation link stays');
    groupsCheck(! SessionUiRoutes::on('passkey-offer') && ! SessionUiRoutes::on('welcome'), 'SessionUiRoutes::on reports both off, which is what the passkey-offer share and the welcome redirect, card and after-join guards read');

    $whole = groupsHost(['enabled' => false]);
    groupsCheck(! in_array('focus.welcome', $names($whole), true) && ! SessionUiRoutes::on('welcome'), 'kit.routes.session-ui.enabled => false still turns off every group');

    foreach ([['invitation' => false], ['invitations' => 'no'], ['welcome' => 0]] as $bad) {
        try {
            groupsHost($bad);
            groupsCheck(false, 'refused: '.json_encode($bad));
        } catch (InvalidArgumentException $error) {
            groupsCheck(str_contains($error->getMessage(), 'kit.routes.session-ui.'.array_key_first($bad)), 'refused at boot with a clear error: '.json_encode($bad).' ('.$error->getMessage().')');
        }
    }
    // kit.routes.session-ui.check_path: the session check at /session by default, with the deprecated /kit/session beside it; a host path moves it
    // (never the group's prefix), and a malformed one stops the boot.
    $uris = fn (Application $app): array => [$app['router']->getRoutes()->getByName('kit.session')?->uri(), $app['router']->getRoutes()->getByName('kit.session.legacy')?->uri()];
    groupsCheck($uris($on) === ['session', 'kit/session'], 'the session check answers at /session, and the deprecated /kit/session beside it ('.json_encode($uris($on)).')');
    $moved = groupsHost(['check_path' => '/auth/check', 'prefix' => 'k']);
    groupsCheck($uris($moved) === ['auth/check', 'kit/session'] && str_contains($matched($moved, 'GET', '/auth/check'), 'SessionStatusController'), 'check_path /auth/check moves it there, never under the prefix, and keeps the deprecated alias ('.json_encode($uris($moved)).')');
    $legacyOnly = groupsHost(['check_path' => '/kit/session']);
    groupsCheck($uris($legacyOnly) === ['kit/session', null], 'check_path /kit/session registers it once, with no alias beside it');
    foreach (['session', '/', '/session/', '/a//b', '/s?x=1', '/s/{id}', '/../x', 'https://x.test/s', 7, ''] as $badPath) {
        try {
            groupsHost(['check_path' => $badPath]);
            groupsCheck(false, 'a malformed check_path is refused: '.json_encode($badPath));
        } catch (InvalidArgumentException $error) {
            groupsCheck(str_contains($error->getMessage(), 'kit.routes.session-ui.check_path'), 'a malformed check_path is refused at boot: '.json_encode($badPath));
        }
    }
    // A host route at check_path stops the boot, naming check_path: the kit's would replace it. A catch-all registered before the kit's routes that
    // merely answers GET /session first (one segment, or `.*` over any depth) boots and logs a warning naming check_path: such a host must still run
    // artisan and package:discover, and a kit form reads the host's HTML as no answer (its `expired` line).
    try {
        groupsHost([], [], "Route::get('session', fn () => 'host session');\n");
        groupsCheck(false, 'a host route at the check path is refused');
    } catch (InvalidArgumentException $error) {
        groupsCheck(str_contains($error->getMessage(), 'kit.routes.session-ui.check_path "/session" is already a route of the host'), 'a host GET /session stops the boot naming check_path ('.$error->getMessage().')');
    }
    foreach (["Route::get('{page}', fn (string \$page) => 'host page '.\$page);\n" => '/{page}', "Route::get('{any}', fn () => 'host spa')->where('any', '.*');\n" => '/{any}'] as $hostRoute => $uri) {
        $caught = groupsHost([], [], $hostRoute);
        $log = (string) @file_get_contents($caught->storagePath('logs/laravel.log'));
        groupsCheck(str_contains($matched($caught, 'GET', '/session'), 'Closure') && str_contains($log, 'WARNING') && str_contains($log, 'kit.routes.session-ui.check_path "/session" does not reach the kit\'s session check') && str_contains($log, '('.$uri.')'), 'a host catch-all '.$uri.' registered first boots, and logs a warning naming check_path ('.trim(substr($log, 0, 220)).')');
    }
    // Each host is probed right after it boots: the probe asks the current application (app()), the last one booted.
    $probe = fn (Application $app): ?array => ($app->make('kit.session-check'))();
    groupsCheck($probe(groupsHost([])) === null, 'kit:preflight\'s probe: GET /session reaches the session check on a host with no catch-all');
    foreach (["Route::get('{page}', fn (string \$page) => 'host page '.\$page);\n" => '/{page}', "Route::get('{any}', fn () => 'host spa')->where('any', '.*');\n" => '/{any}'] as $hostRoute => $uri) {
        $answer = $probe(groupsHost([], [], $hostRoute));
        groupsCheck(($answer['shadowed'] ?? null) === true && $answer['path'] === '/session' && str_starts_with($answer['answer'], 'an HTML page'), 'kit:preflight\'s probe: a host catch-all '.$uri.' answering GET /session first is shadowed, an HTML page ('.json_encode($answer).')');
    }
    $moving = groupsHost([]);
    $moving['config']->set('kit.routes.session-ui.check_path', '/auth/check');
    $answer = $probe($moving);
    groupsCheck(($answer['shadowed'] ?? null) === true && $answer['path'] === '/auth/check' && $answer['answer'] === 'a 404', 'kit:preflight\'s probe: a check_path no route answers is shadowed, a 404 ('.json_encode($answer).')');
    // A production host that trusts only its own hosts (trustHosts(), APP_URL with a sub-path): the probe asks at APP_URL's host, never localhost (a 400
    // there would hide a real shadow), so the check answers, and a /{page} catch-all is still caught. The limiter's config is put back after.
    $trusted = fn (string $hostRoutes = ''): Application => groupsHost([], [], $hostRoutes, ['url' => 'https://app.example.test:8443/portal'], fn ($m) => $m->trustHosts());
    $host = $trusted();
    $limiter = $host['config']->get('cache.limiter');
    groupsCheck($probe($host) === null && $host['config']->get('cache.limiter') === $limiter && $host['config']->get('session.driver') === 'array', 'kit:preflight\'s probe: on a production host with trustHosts() and APP_URL https://app.example.test:8443/portal, GET /session at that host reaches the session check, and the config is put back');
    $answer = $probe($trusted("Route::get('{page}', fn (string \$page) => 'host page '.\$page);\n"));
    groupsCheck(($answer['shadowed'] ?? null) === true && str_starts_with($answer['answer'], 'an HTML page (200)'), 'kit:preflight\'s probe: on that host a /{page} catch-all is shadowed, an HTML page, not a 400 ('.json_encode($answer).')');
    // TrustHosts sets Symfony's trusted hosts statically: the hosts booted after these in this process trust every host again.
    Request::setTrustedHosts([]);
    // A catch-all throttled by the host's own named limiter (RateLimiter::for()): the probe's in-memory limiter keeps the host's named limiters, so the page
    // answers (shadowed) rather than a 500 read as not shadowed, and the app keeps its own limiter, named limiters and all, after the probe. One request a minute: /hello answers only if the probe spent nothing of it.
    $throttled = groupsHost([], [], "\\Illuminate\\Support\\Facades\\RateLimiter::for('pages', fn () => \\Illuminate\\Cache\\RateLimiting\\Limit::perMinute(1));\nRoute::get('hello', fn () => 'hello')->middleware('throttle:pages');\nRoute::get('{page}', fn (string \$page) => 'host page '.\$page)->middleware('throttle:pages');\n");
    $limiter = $throttled->make(RateLimiter::class);
    $answer = $probe($throttled);
    groupsCheck(($answer['shadowed'] ?? null) === true && str_starts_with($answer['answer'], 'an HTML page (200)'), 'kit:preflight\'s probe: a /{page} catch-all with throttle:pages (the host\'s RateLimiter::for(\'pages\')) is shadowed, an HTML page, not a 500 ('.json_encode($answer).')');
    $hello = $throttled->make(\Illuminate\Contracts\Http\Kernel::class)->handle(Request::create('/hello'));
    groupsCheck($throttled->make(RateLimiter::class) === $limiter && $limiter->limiter('pages') !== null && $hello->getStatusCode() === 200 && $throttled['config']->get('session.driver') === 'array' && $throttled['config']->get('cache.stores.kit-preflight-probe') === null, 'kit:preflight\'s probe: after it the app has the same rate limiter, with its named limiter pages, GET /hello (throttle:pages) answers 200 ('.$hello->getStatusCode().'), and no probe store is left in the cache config');
    groupsCheck($probe(groupsHost(['enabled' => false])) === null, 'kit:preflight\'s probe: with session-ui\'s routes off no form asks, so there is nothing to check');
    $hostSession = groupsHost(['check_path' => '/auth/session'], [], "Route::get('session', fn () => 'host session');\n");
    groupsCheck($probe($hostSession) === null, 'kit:preflight\'s probe: with check_path /auth/session beside the host\'s own /session, the check answers');
    groupsCheck(str_contains($matched($hostSession, 'GET', '/session'), 'Closure') && str_contains($matched($hostSession, 'GET', '/auth/session'), 'SessionStatusController'), 'with check_path /auth/session, the host keeps its own /session and the check answers at /auth/session');
    try {
        SessionUiRoutes::on('invitation');
        groupsCheck(false, 'an unknown group name in kit code is refused');
    } catch (LogicException) {
        groupsCheck(true, 'an unknown group name in kit code is refused');
    }

    // kit.home_name: a host that owns `home` (its public landing at "/") names the kit's home `app.home` at /app; the kit's breadcrumbs root there.
    $byName = fn (Application $app, string $name): ?Illuminate\Routing\Route => $app['router']->getRoutes()->getByName($name);
    $kitHome = groupsHost([], ['home' => '/app', 'home_name' => 'app.home'], "Route::get('/', fn () => 'host landing')->name('home');\n");
    groupsCheck($byName($kitHome, 'app.home')?->uri() === 'app' && str_contains($byName($kitHome, 'app.home')->getActionName(), 'HomeController'), 'kit.home_name: the kit\'s home is named app.home, at /app');
    groupsCheck($byName($kitHome, 'home')?->uri() === '/' && str_contains($byName($kitHome, 'home')->getActionName(), 'Closure'), 'kit.home_name: the host\'s own `home` route keeps its name and its "/"');
    $gretel = $kitHome->make(Registry::class);
    $parent = fn (string $name): ?string => $gretel->get($byName($kitHome, $name))?->parent?->resolve([], $gretel)?->name;
    groupsCheck($parent('me.index') === 'app.home' && $parent('focus.welcome') === 'app.home' && $parent('focus.no-workspace') === 'app.home', 'kit.home_name: the account, welcome and no-workspace trails root at app.home ('.json_encode([$parent('me.index'), $parent('focus.welcome')]).')');
    $default = groupsHost([]);
    groupsCheck($byName($default, 'home')?->uri() === '/' && $default->make(Registry::class)->get($byName($default, 'me.index'))?->parent?->resolve([], $default->make(Registry::class))?->name === 'home', 'by default the kit\'s home is still `home` at "/", and trails root there');
    try {
        groupsHost([], ['home_name' => 'bad name!']);
        groupsCheck(false, 'a malformed kit.home_name is refused');
    } catch (InvalidArgumentException $error) {
        groupsCheck(str_contains($error->getMessage(), 'kit.home_name'), 'a malformed kit.home_name is refused at boot ('.$error->getMessage().')');
    }

    echo "Session-ui route groups: registration, names and the host's own invitation route on synthetic hosts. kit.home_name on a host that owns `home`. The guarded pages themselves over HTTP are not driven here.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n".$error->getTraceAsString()."\n");
    exit(1);
}
