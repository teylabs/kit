<?php

namespace Tey\Kit\Features\EarlyAccess\Turnstile;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * POSTs {token, hostname, remote_ip?, subscribe?} to `kit.early_access.verify_url` (docs/early-access.md › The verify endpoint). The reason is read from the
 * JSON whatever the status. No answer, or a body without `ok` (a 422 of Laravel validation JSON is the kit's own bug, so it is reported), reads as
 * `unreachable`: kept unverified, never a pass or a refusal. The Turnstile action is not sent: teylabs.com reads it from Cloudflare's result.
 */
final class HttpTurnstileVerifier implements TurnstileVerifier
{
    public function verify(string $token, string $hostname, ?string $remoteIp, ?array $subscribe): Verdict
    {
        // A widget that never solved sends no token: the visitor is unverified, not the kit's request malformed, so no call and no report.
        if (trim($token) === '') {
            return new Verdict(false, 'missing');
        }
        $payload = array_filter(['token' => $token, 'hostname' => self::bare($hostname), 'remote_ip' => $remoteIp, 'subscribe' => $subscribe], fn ($value): bool => $value !== null);
        try {
            $response = Http::acceptJson()->asJson()->timeout((int) config('kit.early_access.verify_timeout', 5))
                ->post((string) config('kit.early_access.verify_url'), $payload);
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

    /** The hostname alone: no scheme, port, path or trailing dot, lower case. */
    public static function bare(string $hostname): string
    {
        $host = parse_url(str_contains($hostname, '://') ? $hostname : 'http://'.$hostname, PHP_URL_HOST);

        return rtrim(strtolower(is_string($host) ? $host : $hostname), '.');
    }
}
