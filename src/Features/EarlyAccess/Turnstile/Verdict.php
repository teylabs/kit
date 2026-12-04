<?php

namespace Tey\Kit\Features\EarlyAccess\Turnstile;

/** The verify endpoint's answer, as the kit acts on it. `reason` is the endpoint's, or `unreachable` when no answer came. */
final readonly class Verdict
{
    public const REFUSED = ['invalid_token', 'hostname_mismatch'];

    public function __construct(public bool $ok, public ?string $reason = null) {}

    /** A bot: thanked as anyone, nothing kept or sent. */
    public function refused(): bool
    {
        return ! $this->ok && in_array($this->reason, self::REFUSED, true);
    }

    /** Too many checks from here: nothing kept, the person is asked to try again. */
    public function rateLimited(): bool
    {
        return ! $this->ok && $this->reason === 'rate_limited';
    }

    /** Kept with verified=false: the endpoint could not vouch (unknown_hostname, unavailable, unreachable or an unknown answer). */
    public function unverified(): bool
    {
        return ! $this->ok && ! $this->refused() && ! $this->rateLimited();
    }
}
