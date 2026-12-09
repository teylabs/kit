<?php

namespace Tey\Kit\Turnstile;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * POSTs {token, action, hostname, remote_ip?} to `kit.turnstile.verify_url`. The reason is read from the JSON whatever the status. No answer, or a body
 * without `ok` (a 422 of Laravel validation JSON is the kit's own bug, so it is reported), reads as `unreachable`: never a pass or a refusal.
 */
final class HttpTurnstileVerifier implements TurnstileVerifier
{
    public function verify(string $token, string $action, string $hostname, ?string $remoteIp = null): Verdict
    {
        // A widget that never solved sends no token: the visitor is unverified, not the kit's request malformed, so no call and no report.
        if (trim($token) === '') {
            return new Verdict(false, 'missing');
        }
        // The endpoint refuses a malformed action as a validation 422, which would read as unreachable: a wrong action is the caller's bug, so it throws.
        if (preg_match('/\A[A-Za-z0-9_-]{1,32}\z/', $action) !== 1) {
            throw new InvalidArgumentException('A Turnstile action is 1 to 32 of A-Za-z0-9_-: '.$action);
        }
        $payload = array_filter(['token' => $token, 'action' => $action, 'hostname' => self::bare($hostname), 'remote_ip' => $remoteIp], fn ($value): bool => $value !== null);
        try {
            $response = Http::acceptJson()->asJson()->timeout((int) config('kit.turnstile.verify_timeout', 5))
                ->post((string) config('kit.turnstile.verify_url', 'https://teylabs.com/api/turnstile/verify'), $payload);
            $body = $response->json();
        } catch (Throwable $exception) {
            report($exception);

            return new Verdict(false, 'unreachable');
        }
        if (! is_array($body) || ! is_bool($body['ok'] ?? null)) {
            if ($response->status() === 422) {
                report(new RuntimeException('The Turnstile verify endpoint refused the kit\'s request as malformed: '.mb_substr((string) $response->body(), 0, 500)));
            }

            return new Verdict(false, 'unreachable');
        }

        return $body['ok'] ? new Verdict(true) : new Verdict(false, is_string($body['reason'] ?? null) ? $body['reason'] : 'unavailable');
    }

    /** Verifies the token a form posted (`cf-turnstile-response` unless named), for the request's own host and visitor IP. */
    public static function request(Request $request, string $action, string $field = 'cf-turnstile-response'): Verdict
    {
        return app(TurnstileVerifier::class)->verify((string) $request->input($field, ''), $action, $request->getHost(), $request->ip());
    }

    /** The hostname alone: no scheme, port, path or trailing dot, lower case. */
    public static function bare(string $hostname): string
    {
        $host = parse_url(str_contains($hostname, '://') ? $hostname : 'http://'.$hostname, PHP_URL_HOST);

        return rtrim(strtolower(is_string($host) ? $host : $hostname), '.');
    }
}
