<?php

namespace Tey\Kit\Turnstile;

/** Asks teylabs.com whether a Turnstile token is good (docs/turnstile.md). The app holds no Turnstile secret. */
interface TurnstileVerifier
{
    /** @param  string  $action  the action the widget declared, checked exactly by the endpoint */
    public function verify(string $token, string $action, string $hostname, ?string $remoteIp = null): Verdict;
}
