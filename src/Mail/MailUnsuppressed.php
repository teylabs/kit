<?php

namespace Tey\Kit\Mail;

/**
 * Fired when a stop is removed (MailSuppressions::unsuppress()), so that sender's guest and commercial mail reaches the address again. Only a stop that
 * existed fires it. `source` says who removed it: MailSuppressions::SOURCE_STAFF (Settings › Platform mail's "Send them again", with the operator as
 * `actorId`), SOURCE_PROVIDER, or the host's own word. A host listens to log it or lift the address from its mail provider's suppression list.
 */
final class MailUnsuppressed
{
    /** `sender` and `address` lowercased; `workspace` is the stop's scope (null for the platform's own mail); `actorId` is the user who acted, when one did */
    public function __construct(public readonly string $sender, public readonly string $address, public readonly ?string $workspace, public readonly string $source, public readonly ?int $actorId = null) {}
}
