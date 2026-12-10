<?php

// The no-JavaScript Blade components (docs/blade.md): <x-kit::button>, <x-kit::input>, <x-kit::field> and <x-kit::form-card>, rendered by Blade on a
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
                <x-kit::input name="email" type="email" required autocomplete="email" described-by="email-description" />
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
];

$signIn = $pages['sign-in'];
bladeCheck(substr_count($signIn, '<form ') === 1 && str_contains($signIn, 'method="post" action="https://kit.test/sign-in"'), 'sign-in: one plain POST <form> to the action');
bladeCheck(str_contains($signIn, '<input type="hidden" name="_token" value="blade-check-token"'), 'sign-in: the form carries the CSRF token');
bladeCheck(! str_contains($signIn, 'name="_method"'), 'sign-in: a POST is not spoofed');
bladeCheck(str_contains($signIn, '<label id="email-label" for="email"'), 'sign-in: the label names the input');
preg_match('/<input [^>]*id="email"[^>]*>/', $signIn, $input);
foreach (['type="email"', 'name="email"', 'value="fern@"', 'aria-invalid="true"', 'aria-describedby="email-description email-error"', 'required', 'autocomplete="email"'] as $attribute) {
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
bladeCheck(str_contains($get, 'method="get"') && ! str_contains($get, '_token'), 'a GET form carries no token');

$dir = dirname(__DIR__).'/browser/blade';
foreach ($pages as $name => $html) {
    $file = $dir.'/'.$name.'.html';
    if ($write) {
        is_dir($dir) || mkdir($dir, 0777, true);
        file_put_contents($file, $html);
    }
    bladeCheck(is_file($file) && file_get_contents($file) === $html, "browser/blade/{$name}.html matches the render (run with --write after a change)");
}
