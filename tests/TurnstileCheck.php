<?php

// The general Turnstile verifier on a fake HTTP client: the payload it posts, how it reads each answer, and the fake. No network.
use Illuminate\Foundation\Application;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tey\Kit\Turnstile\FakeTurnstileVerifier;
use Tey\Kit\Turnstile\HttpTurnstileVerifier;
use Tey\Kit\Turnstile\TurnstileVerifier;
use Tey\Kit\Turnstile\Verdict;

require $argv[1] ?? 'vendor/autoload.php';

function turnstileCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

try {
    $root = sys_get_temp_dir().'/kit-turnstile-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([Tey\Kit\KitServiceProvider::class])->create();
    $app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
    config(['kit.turnstile.verify_url' => 'https://verify.test/api/turnstile/verify']);

    turnstileCheck(app(TurnstileVerifier::class) instanceof HttpTurnstileVerifier, 'the kit binds HttpTurnstileVerifier');
    $sent = [];
    Http::fake(function (ClientRequest $r) use (&$sent) {
        $sent[] = $r->data();

        return Http::response(['ok' => true]);
    });
    $verdict = app(TurnstileVerifier::class)->verify('tok', 'invoice-start', 'https://App.Example.test:8000/x', '203.0.113.9');
    turnstileCheck($verdict->ok && $sent === [['token' => 'tok', 'action' => 'invoice-start', 'hostname' => 'app.example.test', 'remote_ip' => '203.0.113.9']], 'it posts token, action, the bare hostname and the visitor IP, with no subscribe');

    $answer = function (array $body, int $status) use ($app): void { Http::swap(new Illuminate\Http\Client\Factory); Http::fake(['*' => Http::response($body, $status)]); };
    $answer(['ok' => false, 'reason' => 'invalid_token'], 422);
    $v = app(TurnstileVerifier::class)->verify('bad', 'send-code', 'app.example.test');
    turnstileCheck(! $v->ok && $v->refused() && ! $v->unverified(), 'invalid_token is a refusal');
    $answer(['ok' => false, 'reason' => 'rate_limited'], 429);
    turnstileCheck(app(TurnstileVerifier::class)->verify('t', 'send-code', 'a.test')->rateLimited(), 'rate_limited is read as such');
    $answer(['message' => 'bad', 'errors' => ['hostname' => ['x']]], 422);
    $v = app(TurnstileVerifier::class)->verify('t', 'send-code', 'a.test');
    turnstileCheck(! $v->ok && $v->reason === 'unreachable', 'a validation 422 without ok is unreachable, never a pass');

    $reported = 0;
    app(Illuminate\Contracts\Debug\ExceptionHandler::class)->reportable(function () use (&$reported): void { $reported++; });
    $sent = [];
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(function (ClientRequest $r) use (&$sent) { $sent[] = $r->data(); return Http::response(['message' => 'The token field is required.'], 422); });
    foreach (['', '  '] as $blank) {
        $v = app(TurnstileVerifier::class)->verify($blank, 'send-code', 'a.test');
        turnstileCheck(! $v->ok && $v->reason === 'missing' && $v->unverified() && ! $v->refused(), 'a blank token ('.json_encode($blank).') is missing: unverified, not refused');
    }
    turnstileCheck($sent === [] && $reported === 0, 'a blank token sends nothing and reports nothing');

    $threw = false;
    try {
        app(TurnstileVerifier::class)->verify('t', 'has space', 'a.test');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    turnstileCheck($threw, 'a malformed action throws before anything is sent');

    $fake = new FakeTurnstileVerifier(new Verdict(false, 'invalid_token'));
    $app->instance(TurnstileVerifier::class, $fake);
    $request = Request::create('https://shop.example.test/start', 'POST', ['cf-turnstile-response' => 'abc'], server: ['REMOTE_ADDR' => '198.51.100.2']);
    $v = HttpTurnstileVerifier::request($request, 'invoice-start');
    turnstileCheck($v->refused() && $fake->calls === [['token' => 'abc', 'action' => 'invoice-start', 'hostname' => 'shop.example.test', 'remote_ip' => '198.51.100.2']], 'request() reads the posted token, host and IP, through the bound verifier');
    echo "Turnstile checks on a fake HTTP client; no network.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL '.$e->getMessage()."\n");
    exit(1);
}
