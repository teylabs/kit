<?php

namespace Tey\Kit\Mail;

use Illuminate\Console\Command;

/**
 * Stops one sender's guest and commercial mail to an address, for a request that arrived another way than the stop link: a reply to the support address,
 * or a mail client's List-Unsubscribe `mailto:`. The sender defaults to the platform's own (`mail.from`'s address, no workspace); a workspace's mail takes its
 * From address and `--workspace`, as its stop link would (docs/mail.md, "Stop these emails").
 */
final class SuppressMailCommand extends Command
{
    protected $signature = 'kit:mail:suppress {address : The address that asked to stop} {--sender= : The From address (default: mail.from.address)} {--workspace= : The key of the workspace the mail is sent for (default: none, the platform\'s own mail)}';

    protected $description = 'Stop a sender\'s guest and commercial mail to an address, as its "Stop these emails" link would';

    public function handle(): int
    {
        $address = trim((string) $this->argument('address'));
        $sender = trim((string) ($this->option('sender') ?? config('mail.from.address')));
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false || filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Give the address that asked to stop and a sender (--sender, or mail.from.address), each an email address.');

            return self::FAILURE;
        }
        $workspace = $this->option('workspace');
        MailSuppressions::suppress($sender, $address, is_string($workspace) ? $workspace : null, MailSuppressions::SOURCE_COMMAND);
        $this->info($sender.(is_string($workspace) && $workspace !== '' ? ', for workspace '.$workspace.',' : '').' no longer sends guest or commercial mail to '.mb_strtolower($address).'.');

        return self::SUCCESS;
    }
}
