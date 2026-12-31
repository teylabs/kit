<?php

namespace Tey\Kit\Support;

/**
 * Password managers (1Password, LastPass, Bitwarden, the browser's own) offer to fill and save logins, cards and identities wherever a field looks like
 * one. Kit fields default to not inviting them; only a credential mode opts a field in (docs/password-managers.md). The Vue side is
 * resources/js/components/Kit/Form/passwordManagers.ts, with the same tokens and words.
 */
final class PasswordManagers
{
    /** The credentials a field can hold: the only way a kit field invites a password manager. */
    public const CREDENTIALS = ['username', 'current-password', 'new-password', 'one-time-code'];

    /** 1Password, LastPass and Bitwarden each read their own opt-out. */
    public const IGNORE = ['data-1p-ignore' => '', 'data-lpignore' => 'true', 'data-bwignore' => ''];

    /** Autocomplete tokens that make a field a login, a one-time code, a passkey or a card (and email, which managers fill as a login's username). */
    public const CREDENTIAL_TOKEN = '/^(username|current-password|new-password|one-time-code|webauthn|email|cc-[a-z-]+)$/';

    /** A name, id, label or placeholder a manager reads as a login, a code or a card, matched against words(). */
    public const CREDENTIAL_WORDS = '/\b(e ?mail|password|passwd|pwd|passcode|pass ?phrase|pin|otp|code|key|secret|token|login|username|user name|card number|credit card|cvc|cvv)s?\b/';

    /**
     * The autofill attributes a field renders. With a credential: its token (the caller's own when it names it, such as "username webauthn") and
     * `data-kit-credential`. Otherwise the caller's autocomplete unless it is missing, "on" or a credential or card token (then "off"), plus the opt-outs.
     *
     * @return array<string, string>
     */
    public static function attributes(?string $credential, ?string $autocomplete): array
    {
        $own = self::tokens($autocomplete);
        if ($credential !== null) {
            if (! in_array($credential, self::CREDENTIALS, true)) {
                throw new \InvalidArgumentException("Unknown credential \"{$credential}\"; use one of ".implode(', ', self::CREDENTIALS).'.');
            }

            return ['autocomplete' => in_array($credential, $own, true) ? (string) $autocomplete : $credential, 'data-kit-credential' => $credential];
        }
        $keep = $own !== [] && ! in_array('on', $own, true) && ! self::hasCredentialToken($own);

        return ['autocomplete' => $keep ? (string) $autocomplete : 'off', ...self::IGNORE];
    }

    /** @return list<string> */
    public static function tokens(?string $autocomplete): array
    {
        return array_values(array_filter(preg_split('/\s+/', strtolower(trim((string) $autocomplete))) ?: [], fn (string $token): bool => $token !== ''));
    }

    /** @param  list<string>  $tokens */
    public static function hasCredentialToken(array $tokens): bool
    {
        return self::credentialToken($tokens) !== null;
    }

    /** @param  list<string>  $tokens */
    public static function credentialToken(array $tokens): ?string
    {
        foreach ($tokens as $token) {
            if (preg_match(self::CREDENTIAL_TOKEN, $token) === 1) {
                return $token;
            }
        }

        return null;
    }

    /** A name, id or label split into lower-case words ("apiKey", "api_key" and "API key" all read "api key"). */
    public static function words(?string $value): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', ' ', (string) preg_replace('/([a-z])([A-Z])/', '$1 $2', (string) $value)));
    }

    public static function looksLikeCredential(?string ...$values): bool
    {
        foreach ($values as $value) {
            if (preg_match(self::CREDENTIAL_WORDS, self::words($value)) === 1) {
                return true;
            }
        }

        return false;
    }
}
