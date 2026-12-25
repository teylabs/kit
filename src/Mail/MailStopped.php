<?php

namespace Tey\Kit\Mail;

use Symfony\Component\Mime\Email;

/**
 * Fired by the mailer (MailSuppressions) when a guest or commercial mail skips recipients who stopped its sender, so the skip is never silent: an app listens
 * to tell the person who sent it ("client@example.test asked to stop these emails; copy the link instead"). `cancelled` is true when nobody was left, so
 * nothing was sent; else the message went to the rest. Account mail and mail the reader asked for are never skipped, so never fire it.
 */
final class MailStopped
{
    /** @param  list<string>  $addresses  the skipped recipients, lowercased; `sender` and `workspace` are the scope they stopped (MailSuppressions::url()); `name` is the From name the mail carried, for display only */
    public function __construct(public readonly string $sender, public readonly string $name, public readonly ?string $workspace, public readonly array $addresses, public readonly bool $cancelled, public readonly Email $message) {}
}
