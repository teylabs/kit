<?php

namespace Tey\Kit\Mail;

/**
 * Fired when an address stops a sender (MailSuppressions::suppress()), once per new stop: a repeat of a stop already recorded fires nothing. A host listens to
 * log it or copy it to its mail provider's suppression list. `source` says how it arrived: MailSuppressions::SOURCE_LINK (the signed link or a mail client's
 * one-click), SOURCE_STAFF, SOURCE_COMMAND (`kit:mail:suppress`), SOURCE_PROVIDER (a bounce or complaint the host reports), or the host's own word.
 */
final class MailSuppressed
{
    /** `sender` and `address` lowercased; `workspace` is the stop's scope (null for the platform's own mail); `actorId` is the user who acted, when one did */
    public function __construct(public readonly string $sender, public readonly string $address, public readonly ?string $workspace, public readonly string $source, public readonly ?int $actorId = null) {}
}
