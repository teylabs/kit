<?php

namespace Tey\Kit\Features\EarlyAccess\Turnstile;

/** Asks teylabs.com whether a Turnstile token is good (docs/early-access.md › The verify endpoint). The app holds no Turnstile secret. */
interface TurnstileVerifier
{
    /** @param  array{email: string, name: string}|null  $subscribe  sent only when the person ticked the updates box */
    public function verify(string $token, string $hostname, ?string $remoteIp, ?array $subscribe): Verdict;
}
