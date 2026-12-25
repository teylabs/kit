<?php

namespace Tey\Kit\Telescope;

use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;

/**
 * One Telescope filter for production (docs/deploy.md, Telescope in production), so a guest's successful request writes nothing to telescope_entries and reads nothing from
 * telescope_monitoring, and the database can sleep. In production it keeps, for everyone, reportable exceptions, failed requests (5xx), slow queries and
 * logs at warning or above. A signed-in request and background work (console, queue, schedule) also keep the entries whose type is in `$signedInTypes`,
 * and any entry with a monitored tag. A guest's request keeps nothing else, and never asks for monitored tags, the one lookup that reads the database.
 * `telescope.log_everything` true keeps everything; any environment but production keeps everything as recorded.
 *
 * In production every entry it keeps is redacted first, `log_everything` or not, on top of the app's own hiding: mail, notification and client-request
 * entries keep their metadata only, Fortify's two-factor and confirm-password answers and any `Cache-Control: no-store` answer lose their body, and
 * secret-named keys and JSON pairs, bearer values, command-line secrets, signed-URL parameters and random-looking tokens in URLs are masked wherever
 * they appear, JSON and URL-encoded text included, and so are the updates Telescope stores without filtering (a failed job's exception).
 * laravel/telescope is the app's dependency: nothing in the kit loads this class until the app calls it.
 */
final class ProductionFilter
{
    public const SIGNED_IN_TYPES = [
        EntryType::REQUEST,
        EntryType::EXCEPTION,
        EntryType::LOG,
        EntryType::JOB,
        EntryType::BATCH,
        EntryType::SCHEDULED_TASK,
        EntryType::MAIL,
        EntryType::NOTIFICATION,
        EntryType::CLIENT_REQUEST,
    ];

    public const MASK = '********';

    private const LOUD_LEVELS = ['warning', 'error', 'critical', 'alert', 'emergency'];

    // A key whose value is masked, compared lowercase without separators: one containing these, or equal to one below.
    // A key whose value (a string or a list, never a boolean or a number) is masked, compared lowercase without separators: one containing a part, equal
    // to a key, or starting or ending with `otp`. A timestamp key (`…_at`, `…At`) never is.
    private const SECRET_PARTS = ['secret', 'token', 'password', 'passphrase', 'signature', 'authorization', 'cookie', 'apikey', 'privatekey', 'qrcode', 'qrsvg'];

    private const SECRET_KEYS = ['code', 'recoverycode', 'recoverycodes', 'expires', 'phpauthpw'];

    // A UUID in a path is an id, not a bearer token.
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    // Fortify's answers that are the secret itself (the key, the otpauth QR code, the recovery codes) and the password confirmation, under any prefix.
    private const SENSITIVE_URI = '#(?:^|/)(?:user/(?:two-factor-[a-z-]+|confirmed-two-factor-authentication|confirm-password|confirmed-password-status)|two-factor-challenge)(?:[/?\#]|$)#';

    /** @param  list<string>  $signedInTypes  EntryType values kept for signed-in requests and background work */
    public function __construct(private array $signedInTypes = self::SIGNED_IN_TYPES) {}

    /**
     * Adds the filter to Telescope, from the app's TelescopeServiceProvider::register() in place of its own Telescope::filter(). Telescope keeps an entry
     * only when every filter passes it, so an app filter left beside this one narrows it further.
     *
     * @param  list<string>  $signedInTypes
     */
    public static function register(array $signedInTypes = self::SIGNED_IN_TYPES): void
    {
        Telescope::filter((new self($signedInTypes))(...));
        // Updates to an entry already stored (a failed job's exception) pass no filter: scrub them before each batch is stored.
        Telescope::filterBatch(function (): bool {
            if (app()->isProduction()) {
                foreach (Telescope::$updatesQueue as $update) {
                    $update->changes = self::scrub($update->changes);
                }
            }

            return true;
        });
    }

    public function __invoke(IncomingEntry $entry): bool
    {
        if (! app()->isProduction()) {
            return true;
        }

        $keep = config('telescope.log_everything') || $this->keeps($entry);
        if ($keep) {
            $entry->content = self::redact($entry);
        }

        return $keep;
    }

    private function keeps(IncomingEntry $entry): bool
    {
        if ($entry->isReportableException() || $entry->isFailedRequest() || $entry->isSlowQuery()
            || ($entry->type === EntryType::LOG && in_array($entry->content['level'] ?? null, self::LOUD_LEVELS, true))) {
            return true;
        }

        // A guest's web request: nothing else, and no monitored-tag lookup (it reads telescope_monitoring).
        if (! app()->runningInConsole() && $entry->user === null) {
            return false;
        }

        return in_array($entry->type, $this->signedInTypes, true) || $entry->hasMonitoredTag();
    }

    /** @return array<array-key, mixed> */
    private static function redact(IncomingEntry $entry): array
    {
        $content = $entry->content;
        $content = match ($entry->type) {
            // A body carries links with bearer tokens and one-time codes, so only what identifies the message stays.
            EntryType::MAIL => [
                'mailable' => $content['mailable'] ?? null,
                'queued' => $content['queued'] ?? null,
                'recipients' => array_sum(array_map(fn (string $key): int => is_array($content[$key] ?? null) ? count($content[$key]) : 0, ['to', 'cc', 'bcc'])),
            ] + (isset($content['user']) ? ['user' => $content['user']] : []),
            EntryType::NOTIFICATION => array_intersect_key($content, array_flip(['notification', 'queued', 'notifiable', 'channel', 'user'])),
            EntryType::CLIENT_REQUEST => ['uri' => self::bareUrl((string) ($content['uri'] ?? ''))] + array_intersect_key($content, array_flip(['method', 'response_status', 'duration', 'user'])),
            EntryType::REQUEST => self::sensitiveResponse($content) ? array_merge($content, ['response' => self::MASK]) : $content,
            default => $content,
        };

        return self::scrub($content);
    }

    /** @param  array<array-key, mixed>  $content */
    private static function sensitiveResponse(array $content): bool
    {
        $cacheControl = strtolower((string) (array_change_key_case((array) ($content['response_headers'] ?? []))['cache-control'] ?? ''));

        return preg_match(self::SENSITIVE_URI, (string) parse_url((string) ($content['uri'] ?? ''), PHP_URL_PATH)) === 1 || str_contains($cacheControl, 'no-store');
    }

    private static function scrub(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::scrubString($value);
        }
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && (is_string($item) || is_array($item)) && self::secretKey($key) ? self::MASK : self::scrub($item);
        }

        return $value;
    }

    private static function secretKey(string $key): bool
    {
        if (preg_match('/(?:_at|[a-z]At)$/', $key) === 1) {
            return false;
        }
        $key = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $key));
        if (in_array($key, self::SECRET_KEYS, true) || str_starts_with($key, 'otp') || str_ends_with($key, 'otp')) {
            return true;
        }
        foreach (self::SECRET_PARTS as $part) {
            if (str_contains($key, $part)) {
                return true;
            }
        }

        return false;
    }

    private static function scrubString(string $value): string
    {
        $mask = self::MASK;
        // Each pass in turn. A pass that fails (preg's null, such as a backtracking or JIT stack limit) masks the whole string: never stored whole, never "".
        $passes = [
            // Bearer and Basic credentials, in a header or pasted into text.
            fn (string $v): ?string => preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i', '$1 '.$mask, $v),
            // A JSON pair with a secret name inside a string ("confirm_token":"…", or \"confirm_token\":\"…\" once more escaped): its string value.
            // Possessive, so a long value doesn't exhaust the JIT stack.
            fn (string $v): ?string => preg_replace_callback('/("([^"\\\\]{1,64})"\s*:\s*")((?:[^"\\\\]++|\\\\.)*+)"/', fn (array $m): string => self::secretKey($m[2]) ? $m[1].$mask.'"' : $m[0], $v),
            fn (string $v): ?string => preg_replace_callback('/(\\\\"([^"\\\\]{1,64})\\\\"\s*:\s*\\\\")(.*?)\\\\"/', fn (array $m): string => self::secretKey($m[2]) ? $m[1].$mask.'\\"' : $m[0], $v),
            // A command-line option with a secret name: --token=…, --password …
            fn (string $v): ?string => preg_replace_callback('/(--([A-Za-z0-9_-]+)(?:=|\s+))([^\s"\'-][^\s"\']*+)/', fn (array $m): string => self::secretKey($m[2]) ? $m[1].$mask : $m[0], $v),
            // A query parameter with a secret name (signature, expires, secret, token, code...) or a random-looking value, in plain, HTML, JSON (\u0026)
            // or URL-encoded text (%3F, %26, %3D).
            fn (string $v): ?string => preg_replace_callback('/((?:[?&;]|\\\\u0026|%3F|%26)([A-Za-z0-9_.\-\[\]]+)(?:=|%3D))((?:[^&\s"\'<>#\\\\%]++|%(?!26|3D|3F)[0-9A-Fa-f]{2})++)/i', fn (array $m): string => self::secretKey(rawurldecode($m[2])) || self::randomLooking($m[3]) ? $m[1].$mask : $m[0], $v),
            // A random-looking path segment: an invitation, sign-up, delivery or calendar token. JSON escapes the slash before it as `\/`; an encoded link
            // has %2F.
            fn (string $v): ?string => preg_replace_callback('#(?<=/|%2F|%2f)[A-Za-z0-9_-]{20,}+(?=$|[/?\#&"\'\s<>\\\\.,;:%)\]])#', fn (array $m): string => self::randomLooking($m[0]) ? $mask : $m[0], $v),
        ];
        foreach ($passes as $pass) {
            $value = $pass($value);
            if ($value === null) {
                return $mask;
            }
        }

        return $value;
    }

    /**
     * A token, not a word: 20 characters or more (letters, digits, `-` and `_`), not a UUID, and either random in its mix (lowercase-to-uppercase and
     * letter-to-digit changes on at least a fifth of its neighbouring pairs, which a slug, a CamelCase name or a word never reaches) or with a run of five
     * consonants no word of it has. Some ids look random too (ULIDs, Stripe-style ids, compiled view hashes) and are masked with the tokens.
     */
    private static function randomLooking(string $value): bool
    {
        if (strlen($value) < 20 || preg_match('/^[A-Za-z0-9_-]+$/', $value) !== 1 || preg_match(self::UUID, $value) === 1) {
            return false;
        }
        $changes = 0;
        $pairs = 0;
        foreach (preg_split('/[-_]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            for ($i = 1, $n = strlen($part); $i < $n; $i++) {
                $pairs++;
                [$a, $b] = [$part[$i - 1], $part[$i]];
                $changes += (int) ((ctype_lower($a) && ctype_upper($b)) || (ctype_alpha($a) && ctype_digit($b)) || (ctype_digit($a) && ctype_alpha($b)));
            }
        }

        if ($pairs > 0 && $changes / $pairs >= 0.2) {
            return true;
        }
        // The words of a CamelCase or acronym name (XMLHttpRequest: XML, Http, Request) never hold five consonants in a row.
        $words = preg_split('/[-_0-9]+|(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Nor do they break into three one-letter words, or two of three letters or more with no vowel, as mixed-case random letters do.
        return count(array_filter($words, fn (string $word): bool => strlen($word) === 1)) >= 3
            || count(array_filter($words, fn (string $word): bool => strlen($word) >= 3 && ! ctype_upper($word) && preg_match('/[aeiouy]/i', $word) !== 1)) >= 2
            || array_filter($words, fn (string $word): bool => preg_match('/[bcdfghjklmnpqrstvwxz]{5,}/i', $word) === 1 && ! ctype_upper($word)) !== [];
    }

    /** Scheme, host and path, without the query or fragment. */
    private static function bareUrl(string $url): string
    {
        $parts = parse_url($url);
        if ($parts === false) {
            return self::MASK;
        }
        $origin = isset($parts['host']) ? ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : '';

        return $origin.($parts['path'] ?? '');
    }
}
