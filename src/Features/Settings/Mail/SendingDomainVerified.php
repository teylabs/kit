<?php

namespace Tey\Kit\Features\Settings\Mail;

/**
 * A workspace's custom sending domain was just verified, by Check now or the background re-check: mail now goes from it. Dispatched once, by the
 * check that saw the change. The kit tells nobody itself; an app that wants a notification listens for it.
 */
final readonly class SendingDomainVerified
{
    public function __construct(public int $workspaceId, public string $domain) {}
}
