<?php

// The no-JavaScript Blade components (docs/blade.md): <x-kit::button>, <x-kit::input>, <x-kit::field>, <x-kit::form-card>, <x-kit::action-form>,
// <x-kit::guest-header> and <x-kit::pager>, and <x-kit::brand> in an app's root view before its JavaScript has loaded (boot), rendered by Blade on a
// synthetic app with a session (a fixed CSRF token) and a validation error bag, as two pages from an app's emails use them: a customer's sign-in link
// and a menu owner's one-tap approval. It checks the markup a browser with JavaScript off depends on (a real <form> with the token and the spoofed method,
// a <button type="submit">, a label for each input, the error read as an alert and described), then compares the render with the snapshots in
// browser/blade/, which the browser job opens with JavaScript off (submitting them, axe with contrast in light and dark at 390 and 1280px). After a
// change to the components, run it with --write to refresh them. No network, database or browser.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tey\Kit\Features\FeaturesServiceProvider;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);
$write = in_array('--write', $argv, true);

function bladeCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

$root = sys_get_temp_dir().'/kit-blade-'.bin2hex(random_bytes(8));
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
    mkdir($root.'/'.$dir, 0700, true);
}
file_put_contents($root.'/composer.json', '{"autoload":{"psr-4":{"App\\\\":"app/"}}}');
$app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([FeaturesServiceProvider::class])->create();
$app->make(Kernel::class)->bootstrap();
// After the bootstrap, which installs Laravel's own handler: any failure prints and exits nonzero.
set_exception_handler(function (Throwable $error): void {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
});

/** One page: the guest ground around the card, as the app's pages draw it, with the given errors and old input. */
function bladePage(Application $app, string $title, string $body, array $errors = [], array $old = []): string
{
    $app['config']->set('session.driver', 'array');
    $session = $app['session']->driver();
    $session->flush();
    $session->put('_token', 'blade-check-token');
    $session->put('_old_input', $old);
    $request = Request::create('https://kit.test/');
    $request->setLaravelSession($session);
    $app->instance('request', $request);
    $app['view']->share('errors', (new ViewErrorBag)->put('default', new MessageBag($errors)));

    $card = Blade::render($body);

    return "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title>{$title}</title>\n</head>\n"
        ."<body class=\"bg-background font-sans text-foreground antialiased\">\n<div class=\"flex min-h-svh flex-col items-center justify-center gap-6 bg-muted/40 px-4 py-10 sm:px-6\">\n"
        .trim($card)."\n</div>\n</body>\n</html>\n";
}

$pages = [
    // The sign-in form after a refused email: the old input kept, the error read as an alert and describing the input.
    'sign-in' => bladePage($app, 'Sign in', <<<'BLADE'
        <x-kit::form-card as="main" class="max-w-md" title="Sign in" description="Fern Kitchen takes orders by invitation. Not invited yet? Ask them." action="https://kit.test/sign-in">
            <x-kit::field label="Email" name="email" description="We email you a link; no password.">
                <x-kit::input name="email" type="email" required credential="username" described-by="email-description" />
            </x-kit::field>
            <x-slot:actions><x-kit::button full>Email me a sign-in link</x-kit::button></x-slot:actions>
        </x-kit::form-card>
        BLADE, ['email' => ['Enter an email address like name@example.com.']], ['email' => 'fern@']),
    // The emailed link opened: one tap signs in, a PUT, so opening the link changes nothing.
    'sign-in-confirm' => bladePage($app, 'Welcome back', <<<'BLADE'
        <x-kit::form-card as="main" class="max-w-md" title="Welcome back" description="Sign in to order from Fern Kitchen and see your orders." action="https://kit.test/sign-in/abc" method="put">
            <x-slot:actions><x-kit::button full data-sign-in-confirm>Sign in</x-kit::button></x-slot:actions>
            <x-slot:footer>You stay signed in on this device until you sign out.</x-slot:footer>
        </x-kit::form-card>
        BLADE),
    // A menu owner's one-tap approval: the change as a list, Approve as a PUT, and a link to decline in the discussion.
    'proposal' => bladePage($app, 'Menu change', <<<'BLADE'
        <x-kit::form-card as="main" class="max-w-md" title="Approve this change?" description="Smoked trout salad at Fern Kitchen" action="https://kit.test/proposals/7" method="put">
            <dl class="grid gap-2 text-sm sm:grid-cols-[8rem_1fr]"><dt class="text-muted-foreground">Price</dt><dd>$14 → $16</dd><dt class="text-muted-foreground">Name</dt><dd>Trout salad → Smoked trout salad</dd></dl>
            <x-slot:actions><x-kit::button full data-proposal-approve>Approve</x-kit::button></x-slot:actions>
            <x-slot:footer>This approves this one change, as you. To decline it, <a href="https://kit.test/discussions/7" class="text-foreground underline underline-offset-2">open the discussion</a>.</x-slot:footer>
        </x-kit::form-card>
        BLADE),
    // A link that no longer works: the card with no form, and a link styled as an outline button.
    'gone' => bladePage($app, 'This link no longer works', <<<'BLADE'
        <x-kit::form-card as="main" class="max-w-md" title="This link no longer works">
            <p class="text-sm text-muted-foreground">Ask Fern Kitchen for a new link.</p>
            <x-kit::button variant="outline" href="https://kit.test/">Back to Fern Kitchen</x-kit::button>
        </x-kit::form-card>
        BLADE),
    // A signed-in customer's orders (0.138): the lockup over the card, Sign out as a one-button form beside the heading, the list, and Newer/Older.
    'orders' => bladePage($app, 'My orders', <<<'BLADE'
        <x-kit::guest-header name="Fern Kitchen" href="https://kit.test/" />
        <x-kit::form-card as="main" class="max-w-2xl" title="My orders" description="At Fern Kitchen, signed in as fern@example.com.">
            <x-slot:header-actions><x-kit::action-form action="https://kit.test/sign-out" label="Sign out" variant="outline" data-sign-out /></x-slot:header-actions>
            <ul class="divide-y divide-border rounded-md ring-1 ring-border"><li class="p-4 text-sm">Order 1042 · Picked up</li><li class="p-4 text-sm">Order 1038 · Delivered</li></ul>
            <x-kit::pager newer="https://kit.test/orders?page=1" older="https://kit.test/orders?page=3" :page="2" :pages="3" />
            <x-slot:footer><x-kit::button variant="outline" href="https://kit.test/menu">Order again</x-kit::button></x-slot:footer>
        </x-kit::form-card>
        BLADE),
    // The pager on the first, a middle and the last page (0.138.2): the page stays centred whichever links show.
    'pager' => bladePage($app, 'Pager', <<<'BLADE'
        <x-kit::form-card as="main" class="max-w-2xl" title="Pager">
            <x-kit::pager label="First page" older="https://kit.test/orders?page=2" :page="1" :pages="12" />
            <x-kit::pager label="Middle page" newer="https://kit.test/orders?page=5" older="https://kit.test/orders?page=7" :page="6" :pages="12" />
            <x-kit::pager label="Last page" newer="https://kit.test/orders?page=11" :page="12" :pages="12" />
        </x-kit::form-card>
        BLADE),
];

$signIn = $pages['sign-in'];
bladeCheck(substr_count($signIn, '<form ') === 1 && str_contains($signIn, 'method="post" action="https://kit.test/sign-in"'), 'sign-in: one plain POST <form> to the action');
bladeCheck(str_contains($signIn, '<input type="hidden" name="_token" value="blade-check-token"'), 'sign-in: the form carries the CSRF token');
bladeCheck(! str_contains($signIn, 'name="_method"'), 'sign-in: a POST is not spoofed');
bladeCheck(str_contains($signIn, '<label id="email-label" for="email"'), 'sign-in: the label names the input');
preg_match('/<input [^>]*id="email"[^>]*>/', $signIn, $input);
foreach (['type="email"', 'name="email"', 'value="fern@"', 'aria-invalid="true"', 'aria-describedby="email-description email-error"', 'required', 'autocomplete="username"'] as $attribute) {
    bladeCheck(str_contains($input[0] ?? '', ' '.$attribute), "sign-in: the input has {$attribute}");
}
bladeCheck(str_contains($signIn, '<p id="email-error" role="alert" class="text-sm text-destructive-text">Enter an email address like name@example.com.</p>'), 'sign-in: the error is an alert with the id the input names');
bladeCheck(str_contains($signIn, '<p id="email-description" class="text-sm text-muted-foreground">'), 'sign-in: the description has the id the input names');
bladeCheck(str_contains($signIn, 'data-field-name="email"'), 'sign-in: the field carries data-field-name, as the Vue Field does');
bladeCheck((bool) preg_match('/<button type="submit" class="[^"]*w-full[^"]*bg-primary[^"]*" data-kit-button="primary">Email me a sign-in link<\/button>/', $signIn), 'sign-in: a full-width primary submit button');
bladeCheck((bool) preg_match('/<main class="[^"]*max-w-md[^"]*" aria-labelledby="(form-card-[0-9a-f]{8})" data-kit-form-card>\s*<div class="space-y-2">\s*<h1 id="\1"/', $signIn), 'sign-in: the card is the page\'s <main>, named by its h1');
foreach (['sign-in-confirm', 'proposal'] as $name) {
    bladeCheck(str_contains($pages[$name], '<input type="hidden" name="_method" value="PUT">') && str_contains($pages[$name], 'method="post"'), "{$name}: a PUT is a POST form spoofing PUT");
}
bladeCheck(str_contains($pages['proposal'], '<dl class="grid') && str_contains($pages['proposal'], 'open the discussion</a>.</div>'), 'proposal: the body and the footer land in the card');
bladeCheck(! str_contains($pages['gone'], '<form') && (bool) preg_match('/<a href="https:\/\/kit.test\/" class="[^"]*border-input[^"]*" data-kit-button="outline">Back to Fern Kitchen<\/a>/', $pages['gone']), 'gone: no form, and a link styled as an outline button');
foreach ($pages as $name => $html) {
    bladeCheck(! str_contains($html, '<script'), "{$name}: no script");
}
// 0.138: the form card's header actions, a one-button form, the outline button's own text colour, the guest lockup and the pager.
$orders = $pages['orders'];
bladeCheck((bool) preg_match('/<h1 id="form-card-[0-9a-f]{8}"[^>]*>My orders<\/h1>.*?<\/div>\s*<div class="flex shrink-0 flex-wrap items-center gap-2" data-kit-form-card-header-actions>\s*<form method="post" action="https:\/\/kit.test\/sign-out"/s', $orders), 'orders: Sign out sits in the header actions, beside the heading');
bladeCheck(substr_count($orders, '<form ') === 1 && (bool) preg_match('/<form [^>]*data-kit-action-form>\s*<input type="hidden" name="_token" value="blade-check-token"[^>]*>\s*<button type="submit" class="[^"]*" data-sign-out(?:="data-sign-out")? data-kit-button="outline">Sign out<\/button>\s*<\/form>/', $orders), 'orders: the action form is one POST form with the token and one submit button, its attributes on the button');
bladeCheck((bool) preg_match('/<header class="flex shrink-0 items-center justify-center" data-kit-guest-header>\s*<a href="https:\/\/kit.test\/"[^>]*data-kit-guest-lockup>.*?aria-hidden="true">F<\/span>\s*<span class="truncate text-sm font-semibold">Fern Kitchen<\/span>/s', $orders), 'orders: the guest header links the initial and the name home');
bladeCheck((bool) preg_match('/<nav class="[^"]*" aria-label="Pages" data-kit-pager>\s*<a href="https:\/\/kit.test\/orders\?page=1"[^>]*rel="prev"[^>]*>Newer<\/a>\s*<p[^>]*>Page 2 of 3<\/p>\s*<a href="https:\/\/kit.test\/orders\?page=3"[^>]*rel="next"[^>]*>Older<\/a>/', $orders), 'orders: the pager links Newer (prev) and Older (next) around "Page 2 of 3"');
foreach (['outline' => true, 'primary' => false, 'ghost' => false] as $variant => $own) {
    preg_match('/class="([^"]*)"/', Blade::render('<x-kit::button variant="'.$variant.'">Go</x-kit::button>'), $classes);
    bladeCheck(in_array('text-foreground', explode(' ', $classes[1]), true) === $own, "the {$variant} button ".($own ? 'sets' : 'does not set').' text-foreground');
}
$delete = Blade::render('<x-kit::action-form action="/sessions/4" method="delete" variant="destructive" full>Sign out this device</x-kit::action-form>');
bladeCheck(str_contains($delete, 'value="DELETE"') && str_contains($delete, '_token') && str_contains($delete, 'data-kit-button="destructive"') && str_contains($delete, '>Sign out this device</button>') && str_contains($delete, 'w-full'), 'an action form spoofs DELETE, takes its slot as the label and stretches with full');
bladeCheck(! str_contains(Blade::render('<x-kit::action-form action="/s" method="get" label="Go" />'), '_token'), 'a GET action form carries no token');
$logo = Blade::render('<x-kit::guest-header logo="/logo.svg" logo-dark="/logo-dark.svg" />');
bladeCheck(substr_count($logo, 'alt="'.config('app.name').'"') === 2 && str_contains($logo, 'dark:hidden') && str_contains($logo, 'dark:block') && str_contains($logo, 'href="'.url('/').'"'), 'a guest header with logos shows each in its scheme, named app.name, linking to the root');
$paginator = new Illuminate\Pagination\LengthAwarePaginator(range(1, 10), 30, 10, 1, ['path' => 'https://kit.test/orders']);
$first = Blade::render('<x-kit::pager :paginator="$p" />', ['p' => $paginator]);
bladeCheck(! str_contains($first, 'rel="prev"') && str_contains($first, 'href="https://kit.test/orders?page=2"') && str_contains($first, 'Page 1 of 3'), 'the first page of a paginator has Older only');
bladeCheck((bool) preg_match('/<nav class="grid grid-cols-\[1fr_auto_1fr\][^"]*"[^>]*>\s*<span><\/span>\s*<p[^>]*>Page 1 of 3<\/p>\s*<a [^>]*rel="next"/', $first), 'the first page keeps an empty column where Newer would be, so the page stays centred');
$simple = Blade::render('<x-kit::pager :paginator="$p" />', ['p' => new Illuminate\Pagination\Paginator(range(1, 11), 10, 2, ['path' => 'https://kit.test/orders'])]);
bladeCheck(str_contains($simple, 'rel="prev"') && str_contains($simple, '>Page 2</p>'), 'a simple paginator says the page without a count');
bladeCheck(trim(Blade::render('<x-kit::pager :paginator="$p" />', ['p' => new Illuminate\Pagination\LengthAwarePaginator([1], 1, 10, 1)])) === '', 'one page draws no pager');
$plain = Blade::render('<x-kit::form-card title="Plain" />');
bladeCheck(! str_contains($plain, 'header-actions'), 'a card without header actions draws no header row');
// A bare input outside any field names no error line it doesn't render; a field's explicit error wins over the bag.
$app['view']->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['code' => ['Wrong code.']])));
$bare = Blade::render('<x-kit::input name="code" />');
bladeCheck(str_contains($bare, 'aria-invalid="true"') && ! str_contains($bare, 'aria-describedby'), 'a bare input with an error is invalid but describes nothing it does not render');
$explicit = Blade::render('<x-kit::field label="Code" name="code" error="Too short." />');
bladeCheck(str_contains($explicit, '>Too short.</p>') && ! str_contains($explicit, 'Wrong code.') && str_contains($explicit, 'aria-describedby="code-error"'), "a field's error wins over the bag, and its default input is described by it");
$bracket = Blade::render('<x-kit::field label="Name" name="items[0][name]" id="item-name" />');
$app['view']->share('errors', (new ViewErrorBag)->put('default', new MessageBag(['items.0.name' => ['Name it.']])));
$bracket = Blade::render('<x-kit::field label="Name" name="items[0][name]" id="item-name" />');
bladeCheck(str_contains($bracket, '>Name it.</p>') && str_contains($bracket, 'id="item-name"'), 'a bracket name reads its dot-path error');
$card = Blade::render('<x-kit::form-card title="Delete" action="/x" method="delete"><x-kit::button variant="destructive">Delete</x-kit::button></x-kit::form-card>');
bladeCheck(str_contains($card, 'value="DELETE"') && str_contains($card, 'data-kit-button="destructive"'), 'a DELETE form is spoofed, with a destructive button');
$get = Blade::render('<x-kit::form-card title="Search" action="/s" method="get"><x-kit::input name="q" /></x-kit::form-card>');
// Password managers (docs/password-managers.md): a plain input opts out of each, keeping a caller's non-credential token; a login or card token renders
// "off"; only `credential` invites them, with its token and none of the opt-outs.
$ignores = fn (string $html): bool => str_contains($html, 'data-1p-ignore') && str_contains($html, 'data-lpignore="true"') && str_contains($html, 'data-bwignore');
$plainInput = Blade::render('<x-kit::input name="api_key" />');
bladeCheck(str_contains($plainInput, 'autocomplete="off"') && $ignores($plainInput), 'a plain input has autocomplete off and the 1Password, LastPass and Bitwarden opt-outs');
$named = Blade::render('<x-kit::input name="city" autocomplete="address-level2" />');
bladeCheck(str_contains($named, 'autocomplete="address-level2"') && $ignores($named), "a caller's address token stays, with the opt-outs");
$stray = Blade::render('<x-kit::input name="password" type="password" autocomplete="current-password" />');
bladeCheck(str_contains($stray, 'autocomplete="off"') && ! str_contains($stray, 'current-password') && $ignores($stray), 'a login token without credential renders off');
$login = Blade::render('<x-kit::input name="email" type="email" credential="username" />');
bladeCheck(str_contains($login, 'autocomplete="username"') && str_contains($login, 'data-kit-credential="username"') && ! str_contains($login, 'data-1p-ignore') && substr_count($login, 'autocomplete=') === 1, 'credential="username" invites password managers, once');
bladeCheck(str_contains($get, 'method="get"') && ! str_contains($get, '_token'), 'a GET form carries no token');

// An app's root view while its JavaScript loads (0.186): <x-kit::brand> in the head and Inertia's root as @inertia writes it, empty until Vue mounts. The
// browser job serves it with the app's script held: the brand head's rule draws a spinner in the empty root, gone once the app renders into it.
$app->register(Inertia\ServiceProvider::class);
$boot = "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<title>Dashboard</title>\n"
    .trim(Blade::render('<x-kit::brand :icons="false" />'))."\n<script type=\"module\" src=\"https://kit.test/build/app.js\"></script>\n</head>\n"
    ."<body class=\"bg-background font-sans text-foreground antialiased\">\n".trim(Blade::render('@inertia', ['page' => ['component' => 'Dashboard', 'props' => ['errors' => []], 'url' => '/', 'version' => '']]))."\n</body>\n</html>\n";
bladeCheck(str_contains($boot, '<style>'.Tey\Kit\BrandHead::LOADING_CSS.'</style>') && str_contains($boot, '#app:empty::after{'), 'boot: the brand head draws the spinner in the empty root');
bladeCheck(str_contains($boot, '</script><div id="app"></div>'), 'boot: the root is empty until the app mounts, as @inertia writes it');
bladeCheck(str_contains(Blade::render('<x-kit::brand />'), Tey\Kit\BrandHead::LOADING_CSS), 'the brand head with its icons draws the spinner too');

$dir = dirname(__DIR__).'/browser/blade';
foreach ([...$pages, 'boot' => $boot] as $name => $html) {
    $file = $dir.'/'.$name.'.html';
    if ($write) {
        is_dir($dir) || mkdir($dir, 0777, true);
        file_put_contents($file, $html);
    }
    bladeCheck(is_file($file) && file_get_contents($file) === $html, "browser/blade/{$name}.html matches the render (run with --write after a change)");
}
