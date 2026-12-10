<?php

// The public-form bot trap (docs/honeypot.md): Honeypot::field(), Honeypot::caught() and the `new Honeypot` rule through Laravel's real validator and
// encrypter, with a frozen clock. No session, database or HTTP.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Tey\Kit\Honeypot\Honeypot;
use Tey\Kit\KitServiceProvider;

require $argv[1] ?? 'vendor/autoload.php';

function honeypotCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

try {
    $root = sys_get_temp_dir().'/kit-honeypot-'.bin2hex(random_bytes(8));
    foreach (['bootstrap/cache', 'storage/framework/views', 'storage/logs'] as $dir) {
        mkdir($root.'/'.$dir, 0700, true);
    }
    $app = Application::configure($root)->withExceptions(fn ($e) => null)->withProviders([KitServiceProvider::class])->create();
    $app->make(Kernel::class)->bootstrap();
    config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.cipher' => 'AES-256-CBC']);

    Carbon::setTestNow('2026-12-10 12:00:00');
    $field = Honeypot::field();
    honeypotCheck($field->name === 'website' && $field->startedName === 'form_started' && $field->started !== '' && ! str_contains($field->started, '2026'), 'field() names the trap `website` and the start time `form_started`, encrypted');
    $caught = fn (array $input, ?int $minSeconds = null): bool => Honeypot::caught(Request::create('/contact', 'POST', $input), $minSeconds);
    $errors = fn (array $data, ?Honeypot $rule = null): array => Validator::make($data, ['website' => [$rule ?? new Honeypot]])->errors()->get('website');

    Carbon::setTestNow('2026-12-10 12:00:05');
    honeypotCheck(! $caught(['website' => '', 'form_started' => $field->started]), 'a person: an empty trap sent five seconds after the page is not caught');
    honeypotCheck(! $caught(['form_started' => $field->started]), 'a trap left out of the request is not caught either');
    honeypotCheck($caught(['website' => 'https://spam.example', 'form_started' => $field->started]), 'a filled trap is caught');
    honeypotCheck($caught(['website' => ['x'], 'form_started' => $field->started]), 'an array posted as the trap is caught');
    honeypotCheck($caught(['website' => '']), 'no start time is caught');
    honeypotCheck($caught([]), 'an empty request is caught');
    honeypotCheck($caught(['website' => '', 'form_started' => 'x'.$field->started]), 'a tampered start time is caught');
    honeypotCheck($caught(['website' => '', 'form_started' => Crypt::encryptString((string) Carbon::parse('2026-12-10 11:00:00')->getTimestampMs())]), 'another encrypted value, without the honeypot prefix, is caught');
    honeypotCheck($caught(['website' => '', 'form_started' => Crypt::encrypt(['started' => 1])]), 'an encrypted array is caught');
    honeypotCheck($errors(['website' => 'https://spam.example', 'form_started' => 'nonsense']) === [] && $errors([]) === [], 'the rule tells a bot nothing: a filled trap and an empty request both pass validation');

    Carbon::setTestNow('2026-12-10 12:00:02');
    honeypotCheck($caught(['website' => '', 'form_started' => $field->started]), 'a form sent two seconds after the page is caught (the default minimum is three)');
    honeypotCheck(! $caught(['website' => '', 'form_started' => $field->started], 1), 'minSeconds lowers the minimum for one form');
    config(['kit.honeypot.min_seconds' => 1]);
    honeypotCheck(! $caught(['website' => '', 'form_started' => $field->started]), 'and so does kit.honeypot.min_seconds');

    $message = 'This form was open for a long time. Send it again.';
    Carbon::setTestNow('2026-12-11 11:59:59');
    honeypotCheck($errors(['website' => '', 'form_started' => $field->started]) === [], 'a form sent just inside a day passes the rule');
    Carbon::setTestNow('2026-12-11 12:00:01');
    honeypotCheck($errors(['website' => '', 'form_started' => $field->started]) === [$message], 'a form open longer than a day fails the rule with a plain message, on an empty trap');
    honeypotCheck($errors(['form_started' => $field->started]) === [$message], 'and on an absent trap: the rule is implicit');
    honeypotCheck(! $caught(['website' => '', 'form_started' => $field->started]), 'an old form is a person, not a bot');
    honeypotCheck($errors(['website' => '', 'form_started' => $field->started], new Honeypot(maxSeconds: 200000)) === [], 'maxSeconds raises the limit for one form');
    config(['kit.honeypot.max_seconds' => 200000]);
    honeypotCheck($errors(['website' => '', 'form_started' => $field->started]) === [], 'and so does kit.honeypot.max_seconds');

    Carbon::setTestNow('2026-12-10 12:00:00');
    $named = Honeypot::field('company', 'opened');
    Carbon::setTestNow('2026-12-10 12:00:10');
    $request = Request::create('/contact', 'POST', ['company' => 'Acme', 'opened' => $named->started]);
    honeypotCheck($named->name === 'company' && $named->startedName === 'opened' && Honeypot::caught($request, name: 'company', startedName: 'opened') && ! Honeypot::caught(Request::create('/contact', 'POST', ['company' => '', 'opened' => $named->started]), name: 'company', startedName: 'opened'), 'the field names are the caller\'s when given, in field() and caught()');

    Carbon::setTestNow();
    echo "Honeypot checks on the real validator and encrypter; the browser job checks the <Honeypot> field.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
}
