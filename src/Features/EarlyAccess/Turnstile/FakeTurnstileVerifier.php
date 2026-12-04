<?php

namespace Tey\Kit\Features\EarlyAccess\Turnstile;

/** For tests: answers with the verdict it was given and records each call. `$app->instance(TurnstileVerifier::class, new FakeTurnstileVerifier)`. */
final class FakeTurnstileVerifier implements TurnstileVerifier
{
    /** @var list<array{token: string, hostname: string, remote_ip: ?string, subscribe: ?array{email: string, name: string}}> */
    public array $calls = [];

    public function __construct(public Verdict $verdict = new Verdict(true)) {}

    public function verify(string $token, string $hostname, ?string $remoteIp, ?array $subscribe): Verdict
    {
        $this->calls[] = ['token' => $token, 'hostname' => $hostname, 'remote_ip' => $remoteIp, 'subscribe' => $subscribe];

        return $this->verdict;
    }
}
