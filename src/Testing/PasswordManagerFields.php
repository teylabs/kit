<?php

namespace Tey\Kit\Testing;

use Dom\HTMLDocument;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tey\Kit\Support\PasswordManagers;

/**
 * Test support only. Finds the fields a password manager (1Password, LastPass, Bitwarden, the browser's own) would treat as a login, a one-time code or
 * a card on a page that is not a sign-in page (docs/password-managers.md). Each method returns the offending fields, empty when all is well:
 *
 *     expect(PasswordManagerFields::scan(resource_path('js')))->toBe([]);
 *     expect(PasswordManagerFields::html($page->content()))->toBe([]);
 *
 * A field fails with `type="password"`, an autocomplete token of a login, code or card (username, current-password, new-password, one-time-code,
 * webauthn, email, cc-*), or an email type or a name, id or label like email, password, PIN, code, key, secret or token without an autocomplete and
 * data-1p-ignore, data-lpignore and data-bwignore. A field in a kit credential mode passes when its credential is in `$allow`: a re-entered current
 * password, by default.
 */
final class PasswordManagerFields
{
    /** The kit's credential pages, matched against each scanned path: sign-in, register, reset, confirm-password, two-factor, passkeys and the password change. */
    public const CREDENTIAL_PAGES = ['pages/Auth/', 'pages/Workspace/Account/Password/', 'pages/Workspace/Account/Security/'];

    private const SKIPPED_TYPES = ['hidden', 'checkbox', 'radio', 'submit', 'button', 'reset', 'image', 'range', 'color', 'file'];

    private const REASON_LOOKS = 'looks like a login, code or key field without autocomplete and data-1p-ignore, data-lpignore and data-bwignore';

    /**
     * Audits rendered HTML: a Blade page, an SSR response or a browser's page content. Labels count, by `for`, by nesting and by `aria-labelledby`.
     *
     * @param  list<string>  $allow  credentials (data-kit-credential) a field may hold on this page
     * @return list<string> "<input id=… name=…>: reason"
     */
    public static function html(string $html, array $allow = ['current-password']): array
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $found = [];
        foreach ($document->querySelectorAll('input, textarea') as $field) {
            $labels = [$field->getAttribute('aria-label'), $field->getAttribute('placeholder')];
            $id = $field->getAttribute('id');
            if ($id !== null && $id !== '') {
                foreach ($document->querySelectorAll('label') as $label) {
                    if ($label->getAttribute('for') === $id) {
                        $labels[] = $label->textContent;
                    }
                }
            }
            $wrapper = $field->closest('label');
            if ($wrapper !== null) {
                $labels[] = $wrapper->textContent;
            }
            foreach (preg_split('/\s+/', (string) $field->getAttribute('aria-labelledby')) ?: [] as $labelledBy) {
                $labels[] = $labelledBy !== '' ? $document->getElementById($labelledBy)?->textContent : null;
            }
            $attributes = [];
            foreach ($field->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
            }
            $reasons = self::reasons(strtolower($field->tagName), $attributes, implode(' ', array_filter($labels)), $allow);
            if ($reasons !== []) {
                $found[] = self::describe(strtolower($field->tagName), $attributes).': '.implode('; ', $reasons);
            }
        }

        return $found;
    }

    /**
     * Audits source: every .vue, .vue.stub and .blade.php file under the paths. Raw `<input>` and `<textarea>` tags are read by the rules above from
     * their static attributes (a bound `:type` or `:autocomplete` counts by the string literals in it); the kit's own fields (Input, PasswordInput,
     * Textarea, <x-kit::input>) render the opt-outs themselves, so only their `credential` and type are read. On every page, credential pages included,
     * a kit field (Input, PasswordInput, <x-kit::input>) given a login token without `credential` fails: it renders autocomplete="off", so the manager
     * no longer fills it. The credential pages skip every other rule.
     *
     * @param  string|list<string>  $paths
     * @param  list<string>  $credentialPages  path fragments of the pages that may ask for any credential
     * @param  list<string>  $allow  credentials a field may hold on any other page
     * @return list<string> "path:line <tag …>: reason"
     */
    public static function scan(string|array $paths, array $credentialPages = self::CREDENTIAL_PAGES, array $allow = ['current-password']): array
    {
        $found = [];
        foreach (self::files((array) $paths) as $file) {
            $normal = str_replace('\\', '/', $file);
            $credentialPage = array_filter($credentialPages, fn (string $page): bool => str_contains($normal, $page)) !== [];
            foreach (self::source($file, $allow, $credentialPage) as $line) {
                $found[] = "{$file}:{$line}";
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $allow
     * @return list<string> "line <tag …>: reason"
     */
    private static function source(string $file, array $allow, bool $credentialPage): array
    {
        $text = (string) file_get_contents($file);
        // A Vue file's template only (a <script> can hold "<input" in a string); a Blade file whole, without its {{-- comments --}}.
        if (str_ends_with($file, '.blade.php')) {
            $text = (string) preg_replace_callback('/\{\{--.*?--\}\}/s', fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $text);
        } else {
            $text = (string) preg_replace_callback('/<script\b.*?<\/script>|<style\b.*?<\/style>|<!--.*?-->/s', fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $text);
        }
        $found = [];
        preg_match_all('/<(input|textarea|Input|PasswordInput|Textarea|x-kit::input)(?=[\s\/>])/', $text, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[1] as [$tag, $offset]) {
            $attributes = self::attributes(self::tagSource($text, $offset + strlen($tag)));
            $line = substr_count(substr($text, 0, $offset), "\n") + 1;
            $raw = in_array($tag, ['input', 'textarea'], true);
            $reasons = [];
            // A kit field given a login token without `credential` renders autocomplete="off": the upgrade this check exists to catch, on any page.
            if (in_array($tag, ['Input', 'PasswordInput', 'x-kit::input'], true) && ! isset($attributes['credential']) && ! isset($attributes[':credential'])) {
                $token = PasswordManagers::credentialToken(PasswordManagers::tokens($attributes['autocomplete'] ?? (isset($attributes[':autocomplete']) ? self::literals($attributes[':autocomplete']) : null)));
                if ($token !== null) {
                    $mode = in_array($token, PasswordManagers::CREDENTIALS, true) ? $token : (in_array($token, ['email', 'webauthn'], true) ? 'username' : null);
                    $reasons[] = "autocomplete=\"{$token}\" renders off; ".($mode !== null ? "pass credential=\"{$mode}\"" : 'a card field has no credential mode');
                }
            }
            if ($credentialPage) {
                if ($reasons !== []) {
                    $found[] = "{$line} ".self::describe($tag, $attributes).': '.implode('; ', $reasons);
                }

                continue;
            }
            // A static credential, or each literal a bound one can take; a component forwarding a prop or computed of its own (`:credential="credential"`, `:credential="mode"`) is read where it is used.
            $credentials = isset($attributes['credential']) ? [$attributes['credential']] : (isset($attributes[':credential']) && preg_match('/\A[A-Za-z_$][\w$]*\z/', trim($attributes[':credential'])) !== 1 ? (preg_split('/\s+/', self::literals($attributes[':credential'])) ?: []) : []);
            if (isset($attributes[':credential']) && $credentials === [''] ) {
                $reasons[] = 'a bound credential mode outside a credential page';
            }
            foreach (array_filter($credentials) as $credential) {
                if (! in_array($credential, $allow, true)) {
                    $reasons[] = "credential mode \"{$credential}\" outside a credential page";
                }
            }
            // Input and <x-kit::input> keep the type they are given: a password type outside credential mode is a password field a browser offers to save.
            $type = $attributes['type'] ?? (isset($attributes[':type']) ? self::literals($attributes[':type']) : '');
            if (! $raw && $tag !== 'PasswordInput' && ! isset($attributes['credential']) && ! isset($attributes[':credential']) && preg_match('/(^|\W)password(\W|$)/', $type) === 1) {
                $reasons[] = 'type="password"';
            }
            if ($raw) {
                $reasons = [...$reasons, ...self::reasons($tag, $attributes, '', $allow)];
            }
            if ($reasons !== []) {
                $found[] = "{$line} ".self::describe($tag, $attributes).': '.implode('; ', $reasons);
            }
        }

        return $found;
    }

    /**
     * The rules, over one field's attributes (a bound `:name` counts as `name`, by its string literals) and its label text.
     *
     * @param  array<string, string>  $attributes
     * @param  list<string>  $allow
     * @return list<string>
     */
    private static function reasons(string $tag, array $attributes, string $label, array $allow): array
    {
        $value = fn (string $name): ?string => $attributes[$name] ?? (isset($attributes[":{$name}"]) ? self::literals($attributes[":{$name}"]) : null);
        $type = strtolower($value('type') ?? 'text');
        if ($tag === 'input' && in_array($type, self::SKIPPED_TYPES, true)) {
            return [];
        }
        $credential = $attributes['data-kit-credential'] ?? null;
        if ($credential !== null && in_array($credential, $allow, true)) {
            return [];
        }
        $reasons = [];
        if ($credential !== null) {
            $reasons[] = "credential mode \"{$credential}\" outside a credential page";
        }
        if (preg_match('/(^|\W)password(\W|$)/', $type) === 1) {
            $reasons[] = 'type="password"';
        }
        $autocomplete = PasswordManagers::tokens($value('autocomplete'));
        $token = PasswordManagers::credentialToken($autocomplete);
        if ($token !== null) {
            $reasons[] = "autocomplete=\"{$token}\"";
        }
        $looks = $type === 'email' || PasswordManagers::looksLikeCredential($value('name'), $value('id'), $value('aria-label'), $value('placeholder'), $label);
        $bound = str_contains($attributes['v-bind'] ?? '', 'PASSWORD_MANAGER_IGNORE');
        $ignored = $bound || array_diff_key(PasswordManagers::IGNORE, $attributes) === [];
        $autofill = ($autocomplete !== [] && ! in_array('on', $autocomplete, true)) || isset($attributes[':autocomplete']) || $bound;
        if ($looks && ! ($ignored && $autofill)) {
            $reasons[] = self::REASON_LOOKS;
        }

        return $reasons;
    }

    /** @param  array<string, string>  $attributes */
    private static function describe(string $tag, array $attributes): string
    {
        $id = $attributes['id'] ?? $attributes[':id'] ?? null;
        $name = $attributes['name'] ?? $attributes[':name'] ?? null;

        return "<{$tag}".($id !== null ? " id=\"{$id}\"" : '').($name !== null ? " name=\"{$name}\"" : '').'>';
    }

    /** The string literals in a bound expression, joined: `cond ? 'password' : 'text'` reads "password text". */
    private static function literals(string $expression): string
    {
        preg_match_all('/\'([^\']*)\'|`([^`]*)`/', $expression, $matches);

        return implode(' ', array_filter([...$matches[1], ...$matches[2]]));
    }

    /** A tag's attribute source, from after its name to its closing `>` outside quotes. */
    private static function tagSource(string $text, int $from): string
    {
        $quote = null;
        for ($i = $from, $length = strlen($text); $i < $length; $i++) {
            $char = $text[$i];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '>') {
                return substr($text, $from, $i - $from);
            }
        }

        return substr($text, $from);
    }

    /** @return array<string, string> attribute name => value ('' for a bare attribute); `v-bind:x` reads as `:x` */
    private static function attributes(string $source): array
    {
        preg_match_all('/([^\s=\/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'))?/', $source, $matches, PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            $name = (string) preg_replace('/^v-bind(?=:)/', '', $match[1]);
            $attributes[$name] = ($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '');
        }

        return $attributes;
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    private static function files(array $paths): array
    {
        $files = [];
        foreach ($paths as $path) {
            if (is_file($path)) {
                $files[] = $path;

                continue;
            }
            if (! is_dir($path)) {
                // Fail closed: a path that is not there scans nothing, which would pass.
                throw new \InvalidArgumentException("PasswordManagerFields::scan: {$path} is not a file or directory.");
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $name = $file->getPathname();
                if (! str_contains($name, '/node_modules/') && (str_ends_with($name, '.vue') || str_ends_with($name, '.vue.stub') || str_ends_with($name, '.blade.php'))) {
                    $files[] = $name;
                }
            }
        }
        sort($files);

        return $files;
    }
}
