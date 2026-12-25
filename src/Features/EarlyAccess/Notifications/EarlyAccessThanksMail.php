<?php

namespace Tey\Kit\Features\EarlyAccess\Notifications;

use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tey\Kit\Mail\FluentMailMessage;

/**
 * To the person who asked: a short, personal, branded thank-you whose wording and signature are `kit.early_access.mail`. It names no date. Replies reach
 * `kit.early_access.reply_to`, else mail.from.
 */
class EarlyAccessThanksMail extends Notification
{
    public function __construct(public readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): FluentMailMessage
    {
        $mail = (array) config('kit.early_access.mail', []);
        $first = trim(strtok($this->name, ' ') ?: $this->name);
        $words = fn (string $text): string => strtr($text, [':app' => (string) config('app.name'), ':first' => $first]);
        $signer = (string) ($mail['signature']['name'] ?? null ?: config('mail.from.name') ?: config('app.name'));
        $replyTo = (string) (config('kit.early_access.reply_to') ?: config('mail.from.address'));

        // external(): they have no account, so the footer offers "Stop these emails", never a link to an account.
        $message = (new FluentMailMessage)
            ->external()
            ->subject($words((string) ($mail['subject'] ?? 'Thanks for asking about :app')))
            ->preheader($words((string) ($mail['preheader'] ?? '')))
            ->paragraph($words((string) ($mail['greeting'] ?? 'Hi :first,')));
        if ($replyTo !== '') {
            // Set on the finished message, it replaces the branded mailer's default Reply-To instead of adding to it.
            $message->withSymfonyMessage(fn (Email $email) => $email->replyTo(new Address($replyTo, $signer)));
        }
        foreach ((array) ($mail['paragraphs'] ?? []) as $paragraph) {
            $message->paragraph($words((string) $paragraph));
        }
        $company = $mail['signature']['company'] ?? null;
        $signature = e($signer).($company !== null && $company !== '' ? "  \n".e((string) $company) : '');

        return $message->markdown($signature);
    }
}
