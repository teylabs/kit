<?php

namespace Tey\Kit\Mail;

use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tey\Kit\Brand;

/**
 * "Stop these emails": a reader with no account stops one sender's mail to their address, without signing in. A sender is the From address and the workspace
 * the mail is sent for (FluentMailMessage::forWorkspace(), or the workspace mail identity), never the From name, so a stop holds when a workspace is renamed. The footer links the `kit-stop:` placeholder
 * (Brand::MAIL_STOP); as the message is sent, handle() swaps in a signed link for its From and its one recipient's address and adds the List-Unsubscribe headers, so a mail
 * client's own unsubscribe button does the same. The link opens a page that asks first, so a scanner that follows every link stops nothing; its button (and
 * a client's one-click POST) records the pair in `mail_suppressions`. A guest or commercial mail from that sender to that address is then skipped. Mail the
 * reader asked for (a sign-in code) and account mail are always sent.
 */
final class MailSuppressions
{
    public const string TABLE = 'mail_suppressions';

    public const string ROUTE = 'kit.mail.stop';

    /** Whether the table exists, remembered once it does: before migrate nothing is suppressed or recorded, and a worker started then sees the table once it is there. */
    private static bool $migrated = false;

    /**
     * The signed link that stops one sender's mail to `$address`, on app.url. A sender is its From address and the workspace the mail is sent for (null for the
     * platform's own mail), so on the platform's shared From address one workspace's stop never stops another's, nor the kit's own mail. The From name is no
     * part of it: renaming a workspace or the product changes the name, and a stop must hold (CASL, CAN-SPAM). Signed relative to the host, so a proxy's
     * scheme or host can't break it.
     */
    public static function url(string $sender, string $address, int|string|null $workspace = null): string
    {
        $scope = self::scope($sender, $workspace);

        return MailUrl::to(URL::signedRoute(self::ROUTE, array_filter(['sender' => $scope['sender'], 'workspace' => $scope['workspace'], 'address' => self::normal($address)], fn (string $value): bool => $value !== ''), absolute: false));
    }

    /** Stops that sender's guest and commercial mail to `$address`: the stop link's POST, and `kit:mail:suppress` for a request that reached the support address. */
    public static function suppress(string $sender, string $address, int|string|null $workspace = null): void
    {
        DB::table(self::TABLE)->insertOrIgnore([...self::scope($sender, $workspace), 'address' => self::normal($address), 'created_at' => now()]);
    }

    /** Whether `$address` stopped that sender (the same From address and workspace, whatever its From name now). A sender that can say so checks this before sending. */
    public static function suppressed(string $sender, string $address, int|string|null $workspace = null): bool
    {
        self::$migrated = self::$migrated || Schema::hasTable(self::TABLE);

        return self::$migrated && DB::table(self::TABLE)->where(self::scope($sender, $workspace))->where('address', self::normal($address))->exists();
    }

    /** @return array{sender: string, workspace: string} */
    private static function scope(string $sender, int|string|null $workspace): array
    {
        return ['sender' => self::normal($sender), 'workspace' => trim((string) $workspace)];
    }

    /**
     * On MessageSending: a kit mail to a guest, or a commercial one, skips every To, Cc and Bcc address that stopped its sender, and is not sent (false cancels
     * it) only when nobody is left. A skip is never silent: it logs a notice and fires MailStopped. Then the stop placeholder becomes a link. When the message
     * goes to exactly one address, it is signed for that address and the message gets List-Unsubscribe (a `mailto:` to the support address when it is one, then
     * the signed link) and List-Unsubscribe-Post. Else, so no recipient can stop another's mail, it is the support contact and there is no List-Unsubscribe.
     */
    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;
        $from = $message->getFrom()[0] ?? null;
        $optional = ($event->data['kitRecipient'] ?? null) === 'guest' || ($event->data['kitCommercial'] ?? false) === true;
        if ($from === null) {
            return null;
        }
        $workspace = filled($event->data['kitWorkspace'] ?? null) ? (string) $event->data['kitWorkspace'] : null;
        $name = $from->getName();
        if ($optional) {
            $keep = fn (array $addresses): array => array_values(array_filter($addresses, fn (Address $address): bool => ! self::suppressed($from->getAddress(), $address->getAddress(), $workspace)));
            $all = [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()];
            [$to, $cc, $bcc] = [$keep($message->getTo()), $keep($message->getCc()), $keep($message->getBcc())];
            $stopped = array_values(array_diff(array_map(fn (Address $a): string => self::normal($a->getAddress()), $all), array_map(fn (Address $a): string => self::normal($a->getAddress()), [...$to, ...$cc, ...$bcc])));
            if ($stopped !== []) {
                // Never silent: the sender learns who was skipped (an app listens to tell the person who sent it), and the log says so.
                $cancelled = $to === [] && $cc === [] && $bcc === [];
                Log::notice($cancelled ? 'Mail not sent: every recipient stopped this sender.' : 'Mail sent without the recipients who stopped this sender.', ['sender' => self::normal($from->getAddress()), 'name' => $name, 'workspace' => $workspace, 'stopped' => $stopped, 'subject' => $message->getSubject()]);
                event(new MailStopped(self::normal($from->getAddress()), $name, $workspace, $stopped, $cancelled, $message));
                if ($cancelled) {
                    return false;
                }
            }
            $headers = $message->getHeaders();
            foreach (['To' => $to, 'Cc' => $cc, 'Bcc' => $bcc] as $header => $addresses) {
                $headers->remove($header);
                if ($addresses !== []) {
                    $headers->addMailboxListHeader($header, $addresses);
                }
            }
        }
        if (! str_contains((string) $message->getHtmlBody(), Brand::MAIL_STOP) && ! str_contains((string) $message->getTextBody(), Brand::MAIL_STOP)) {
            return null;
        }
        $recipients = [...$message->getTo(), ...$message->getCc(), ...$message->getBcc()];
        if (count($recipients) !== 1) {
            self::replace($message, self::supportStop(is_array($event->data['kitBrand'] ?? null) ? $event->data['kitBrand'] : Brand::mailBrand()));

            return null;
        }
        $url = self::url($from->getAddress(), $recipients[0]->getAddress(), $workspace);
        self::replace($message, $url);
        if (! $message->getHeaders()->has('List-Unsubscribe')) {
            // RFC 2369 and 8058: the support address, asked by mail, then the signed link a client POSTs to in one click.
            $support = (string) ((is_array($event->data['kitBrand'] ?? null) ? $event->data['kitBrand'] : Brand::mailBrand())['support']['url'] ?? '');
            $mailto = str_starts_with($support, 'mailto:') ? '<'.self::supportStop(['support' => ['url' => $support]]).'>, ' : '';
            $message->getHeaders()->addTextHeader('List-Unsubscribe', $mailto.'<'.$url.'>');
            $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
        }

        return null;
    }

    /** Where "Stop these emails" goes when no one link fits every recipient: the support contact, a `mailto:` with the subject "Stop these emails", else app.url. */
    private static function supportStop(array $brand): string
    {
        $support = (string) ($brand['support']['url'] ?? '');
        if ($support === '') {
            return MailUrl::to('/');
        }

        return str_starts_with($support, 'mailto:') && ! str_contains($support, '?') ? $support.'?subject='.rawurlencode(__('Stop these emails')) : $support;
    }

    /**
     * The stop page: GET asks, POST (its button, or a mail client's one-click) records. Both under the `signed:relative` middleware, and only the signed query
     * is read, never a form body. The URL holds the address and its signature, so it is never cached, indexed or sent on as a referrer.
     */
    public function __invoke(Request $request): mixed
    {
        [$sender, $address, $workspace] = [(string) $request->query('sender'), (string) $request->query('address'), (string) $request->query('workspace')];
        $done = $request->isMethod('POST');
        if ($done) {
            self::suppress($sender, $address, $workspace);
        }

        return response()->view('kit::mail-stop', ['sender' => $sender, 'address' => $address, 'done' => $done, 'action' => $request->getRequestUri(), 'name' => Brand::name()])
            ->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    private static function replace(Email $message, string $url): void
    {
        if (is_string($html = $message->getHtmlBody())) {
            $message->html(str_replace(Brand::MAIL_STOP, e($url), $html));
        }
        if (is_string($text = $message->getTextBody())) {
            $message->text(str_replace(Brand::MAIL_STOP, $url, $text));
        }
    }

    private static function normal(string $address): string
    {
        return mb_strtolower(trim($address));
    }

    /** Forgets whether the table exists (for checks that migrate within one process). */
    public static function forget(): void
    {
        self::$migrated = false;
    }
}
