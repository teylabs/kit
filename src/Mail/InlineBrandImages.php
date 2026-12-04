<?php

namespace Tey\Kit\Mail;

use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;

/**
 * The brand's images reach mail as inline CID attachments, never as remote or data images: the header's `src="kit-lockup:"` (the lockup) and `src="kit-mark:"` (the mark a
 * host's own view may still use) become `cid:` references to the local PNGs in `mail.brand`, embedded in the message. A placeholder with no file stays out of the views.
 * Each part gets a fixed Content-ID (`kit-lockup@{app host}`) that the html names as written: Symfony rewrites `cid:{name}` only when it builds the MIME itself
 * (SMTP), while an API transport (Resend, Postmark) sends getHtmlBody() unchanged with the part's getContentId(), so the two must already agree.
 */
final class InlineBrandImages
{
    /** placeholder => [content id, the `mail.brand` key that holds its file] */
    private const array IMAGES = ['kit-lockup' => 'lockup', 'kit-mark' => 'mark'];

    public function handle(MessageSending $event): void
    {
        self::embed($event->message);
    }

    /** @param  array<string, mixed>|null  $brand  a message's own `mail.brand` (FluentMailMessage::as()); null reads the configured one */
    public static function embed(Email $message, ?array $brand = null): void
    {
        foreach (self::IMAGES as $id => $key) {
            $html = $message->getHtmlBody();
            $file = $brand !== null ? ($brand[$key] ?? null) : config('mail.brand.'.$key);
            $file = is_array($file) ? ($file['file'] ?? null) : $file;
            if (is_string($html) && is_string($file) && is_file($file) && str_contains($html, 'src="'.$id.':"')) {
                $part = (new DataPart(new File($file), $id, 'image/png'))->setContentId($id.'@'.(parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost'))->asInline();
                $message->addPart($part);
                $message->html(str_replace('src="'.$id.':"', 'src="cid:'.$part->getContentId().'"', $html));
            }
        }
    }
}
