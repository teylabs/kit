<?php

namespace Tey\Kit\Turnstile;

/** For tests: answers with the verdict it was given and records each call. `$app->instance(TurnstileVerifier::class, new FakeTurnstileVerifier)`. */
final class FakeTurnstileVerifier implements TurnstileVerifier
{
    /** @var list<array{token: string, action: string, hostname: string, remote_ip: ?string}> */
    public array $calls = [];

    public function __construct(public Verdict $verdict = new Verdict(true)) {}

    public function verify(string $token, string $action, string $hostname, ?string $remoteIp = null): Verdict
    {
        $this->calls[] = ['token' => $token, 'action' => $action, 'hostname' => $hostname, 'remote_ip' => $remoteIp];

        return $this->verdict;
    }
}
