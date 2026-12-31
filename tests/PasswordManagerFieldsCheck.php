<?php

// Password managers (docs/password-managers.md): PasswordManagers::attributes(), the opt-outs every kit field renders outside credential mode, and the
// audit apps run in their gates, PasswordManagerFields::html() over the shared fixture (tests/fixtures/password-managers/fields.html, which the browser
// job's ?password-managers also runs through auditPasswordManagerFields()) and PasswordManagerFields::scan() over synthetic source and over the kit's
// own pages and components. Also reads the kit's auth stubs for their credential modes. No network, database or browser.
use Tey\Kit\Support\PasswordManagers;
use Tey\Kit\Testing\PasswordManagerFields;

require $argv[1] ?? 'vendor/autoload.php';

function passwordManagerCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}

$root = dirname(__DIR__);
chdir($root);

try {
    $ignore = ['data-1p-ignore' => '', 'data-lpignore' => 'true', 'data-bwignore' => ''];
    passwordManagerCheck(PasswordManagers::attributes(null, null) === ['autocomplete' => 'off', ...$ignore], 'a plain field renders autocomplete off and the 1Password, LastPass and Bitwarden opt-outs');
    passwordManagerCheck(PasswordManagers::attributes(null, 'street-address') === ['autocomplete' => 'street-address', ...$ignore], "a caller's address token stays, with the opt-outs");
    foreach (['on', 'current-password', 'new-password', 'username', 'one-time-code', 'email', 'cc-number', 'section-billing cc-exp', 'username webauthn'] as $token) {
        passwordManagerCheck(PasswordManagers::attributes(null, $token)['autocomplete'] === 'off', "autocomplete=\"{$token}\" without a credential renders off");
    }
    passwordManagerCheck(PasswordManagers::attributes('username', 'email') === ['autocomplete' => 'username', 'data-kit-credential' => 'username'], 'credential mode renders its own token and no opt-outs');
    passwordManagerCheck(PasswordManagers::attributes('username', 'username webauthn')['autocomplete'] === 'username webauthn', "credential mode keeps a caller's token that names it");
    try {
        PasswordManagers::attributes('cc-number', null);
        $unknown = false;
    } catch (InvalidArgumentException) {
        $unknown = true;
    }
    passwordManagerCheck($unknown, 'an unknown credential is refused');

    // The shared fixture: html() flags exactly the fields marked data-expect="flag".
    $fixture = (string) file_get_contents('tests/fixtures/password-managers/fields.html');
    $document = Dom\HTMLDocument::createFromString($fixture, LIBXML_NOERROR);
    $expected = [];
    foreach ($document->querySelectorAll('[data-expect="flag"]') as $field) {
        $expected[] = $field->getAttribute('id');
    }
    $flagged = array_map(fn (string $line): string => preg_match('/ id="([^"]+)"/', $line, $m) === 1 ? $m[1] : $line, PasswordManagerFields::html($fixture));
    passwordManagerCheck(count($expected) > 8 && $flagged === $expected, 'html() flags exactly the fixture\'s marked fields: '.implode(', ', $expected));
    passwordManagerCheck(in_array('<input id="user" name="handle">: autocomplete="username"', PasswordManagerFields::html($fixture), true), 'each finding names the field and the reason');
    passwordManagerCheck(PasswordManagerFields::html($fixture, ['current-password', 'one-time-code']) !== PasswordManagerFields::html($fixture) && ! in_array('otp', array_map(fn ($l) => preg_match('/ id="([^"]+)"/', $l, $m) === 1 ? $m[1] : '', PasswordManagerFields::html($fixture, ['current-password', 'one-time-code'])), true), '`allow` lets a credential mode through');

    // scan() over synthetic source: the credential page is skipped, script text and comments are not markup, a `>` inside quotes does not end a tag.
    $base = 'tests/fixtures/password-managers/src';
    $found = PasswordManagerFields::scan($base);
    // Each finding as "file:line tag id", or the name when there is no id.
    $short = array_map(fn (string $line): string => (string) preg_replace_callback('/^'.preg_quote($base.'/', '/').'([^:]+:\d+) <([^ >]+)(?: id="([^"]+)")?(?: name="([^"]+)")?>.*$/', fn (array $m): string => "{$m[1]} {$m[2]} ".(($m[3] ?? '') !== '' ? $m[3] : ($m[4] ?? '')), $line), $found);
    $want = [
        'pages/Auth/Login/Page.vue:5 PasswordInput stale-password',
        'pages/Auth/Login/Page.vue:6 Input stale-email',
        'pages/Settings/Mail.vue:8 Input smtp-user',
        'pages/Settings/Mail.vue:11 input raw-pass',
        'pages/Settings/Mail.vue:13 input raw-email',
        'pages/Settings/Mail.vue:15 Input typed-pass',
        'pages/Settings/Mail.vue:17 input after-gt',
        'pages/Settings/Mail.vue:18 Input old-user',
        'pages/Settings/sign-in.blade.php:2 x-kit::input email',
        'pages/Settings/sign-in.blade.php:4 input door_pin',
    ];
    passwordManagerCheck($short === $want, "scan() flags exactly the synthetic source's offenders, by file and line, the credential page only for a kit field whose login token renders off:\n  ".implode("\n  ", $short));
    $all = PasswordManagerFields::scan($base, credentialPages: []);
    passwordManagerCheck(count(array_filter($all, fn (string $line): bool => str_contains($line, 'Auth/Login/Page.vue'))) === 4, 'with no credential pages, the sign-in page is read by every rule');
    $stale = array_values(array_filter($found, fn (string $line): bool => str_contains($line, 'stale')));
    passwordManagerCheck(str_ends_with($stale[0], 'autocomplete="current-password" renders off; pass credential="current-password"') && str_ends_with($stale[1], 'autocomplete="email" renders off; pass credential="username"'), 'a kit field with a login token and no credential names the credential to pass');
    try {
        PasswordManagerFields::scan('tests/fixtures/password-managers/missing');
        $missing = false;
    } catch (InvalidArgumentException) {
        $missing = true;
    }
    passwordManagerCheck($missing, 'a path that is not there fails closed');

    // The kit's own pages and components invite no password manager outside its credential pages.
    $kit = PasswordManagerFields::scan(['resources/features', 'resources/js/components', 'resources/views']);
    passwordManagerCheck($kit === [], "the kit's pages, components and Blade views pass:\n  ".implode("\n  ", $kit));

    // The kit's auth pages use credential mode for each credential field.
    $stub = fn (string $path): string => (string) file_get_contents("resources/features/{$path}/Page.vue.stub");
    $modes = [
        'session-ui/pages/Auth/Login' => ['id="email"' => 'username', 'id="password"' => 'current-password'],
        'session-ui/pages/Auth/Register' => ['id="email"' => 'username', 'id="password"' => 'new-password', 'id="password_confirmation"' => 'new-password'],
        'session-ui/pages/Auth/ResetPassword' => ['id="email"' => 'username', 'id="password"' => 'new-password', 'id="password_confirmation"' => 'new-password'],
        'session-ui/pages/Auth/ForgotPassword' => ['id="email"' => 'username'],
        'session-ui/pages/Auth/ConfirmPassword' => ['id="password"' => 'current-password'],
        'session-ui/pages/Auth/TwoFactor' => ['id="code"' => 'one-time-code', 'id="recovery_code"' => 'one-time-code'],
        'workspace-ui/pages/Auth/Invitation/Show' => ['id="invite-email"' => 'username', 'id="password"' => 'new-password'],
        'workspace-ui/pages/Workspace/Account/Password' => ['id="current-password"' => 'current-password', 'id="new-password"' => 'new-password'],
        'workspace-ui/pages/Workspace/Account/Security' => ['id="two-factor-code"' => 'one-time-code', 'id="passkey-add-password"' => 'current-password'],
    ];
    foreach ($modes as $page => $fields) {
        foreach ($fields as $field => $credential) {
            passwordManagerCheck(preg_match('/<(?:Input|PasswordInput) '.preg_quote($field, '/').'[^>]*\scredential="'.preg_quote($credential, '/').'"/', $stub($page)) === 1, "{$page}: {$field} is credential=\"{$credential}\"");
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL '.$error->getMessage()."\n");
    exit(1);
}
