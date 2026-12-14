<?php

namespace Tey\Kit\Turnstile;

/** The verify endpoint's answer. `reason` is the endpoint's (invalid_token, hostname_mismatch, unknown_hostname, rate_limited, unavailable), or `unreachable` when no answer came. */
final readonly class Verdict
{
    public const REFUSED = ['invalid_token', 'hostname_mismatch'];

    public function __construct(public bool $ok, public ?string $reason = null) {}

    /** The token was checked and is bad: treat the caller as a bot. */
    public function refused(): bool
    {
        return ! $this->ok && in_array($this->reason, self::REFUSED, true);
    }

    /** Too many checks from here: ask the person to try again. */
    public function rateLimited(): bool
    {
        return ! $this->ok && $this->reason === 'rate_limited';
    }

    /** The endpoint could not vouch either way (unknown_hostname, unavailable, unreachable or an unknown answer): the app decides whether to fail closed. */
    public function unverified(): bool
    {
        return ! $this->ok && ! $this->refused() && ! $this->rateLimited();
    }
}
