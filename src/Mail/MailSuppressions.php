<?php

namespace Tey\Kit\Mail;

use Illuminate\Database\Query\Builder;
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
 * "Stop these emails": a reader with no account stops one sender's mail to their address, without signing in. A sender is the workspace the mail is sent for
 * (FluentMailMessage::forWorkspace(), or the workspace mail identity), whatever its From address and name: under CASL the workspace (the company) is the
 * sender, so a stop holds when it is renamed, verifies or loses its own domain, or its shared address changes. The platform's own mail, with no workspace,
 * is the host's stop scope (`kit.mail.stop_scope`, for a single company that sends from several From addresses) when it set one, else its From address.
 * The footer links the `kit-stop:` placeholder (Brand::MAIL_STOP); as the message is sent, handle() swaps in a signed link for its From and its one recipient's address and adds the List-Unsubscribe headers, so a mail
 * client's own unsubscribe button does the same. The link opens a page that asks first, so a scanner that follows every link stops nothing; its button (and
 * a client's one-click POST) records the pair in `mail_suppressions`. A guest or commercial mail from that sender to that address is then skipped. Mail the
 * reader asked for (a sign-in code), account mail and transactional mail (an invoice they're owed) are always sent. Every new stop fires MailSuppressed and
 * every removed one MailUnsuppressed, each with its source.
 */
final class MailSuppressions
{
    public const string TABLE = 'mail_suppressions';

    public const string ROUTE = 'kit.mail.stop';

    /** The signed "Stop these emails" link, or a mail client's one-click POST to it. */
    public const string SOURCE_LINK = 'link';

    /** An operator, from Settings › Platform mail ("Send them again"). */
    public const string SOURCE_STAFF = 'staff';

    /** `kit:mail:suppress`, for a request that reached the support address. */
    public const string SOURCE_COMMAND = 'command';

    /** The mail provider: a bounce or complaint the host reports, or a provider's own list it syncs. */
    public const string SOURCE_PROVIDER = 'provider';

    /** The host's own call, when it names no source. */
    public const string SOURCE_APP = 'app';

    /** What `kit.mail.stop_scope` is stored as: a scope label of its own, so it never names a workspace's key. */
    private const string HOST_SCOPE = 'scope:';

    /** Whether the table exists, remembered once it does: before migrate nothing is suppressed or recorded, and a worker started then sees the table once it is there. */
    private static bool $migrated = false;

    /**
     * The signed link that stops one sender's mail to `$address`, on app.url. A sender is the workspace the mail is sent for (null for the platform's own
     * mail: the host's stop scope, else its From address), so on the platform's shared From address one workspace's stop never stops another's, nor the
     * kit's own mail. The From name is no part of it, nor, for a workspace or a stop scope, the From address: a rename or a new domain changes them, and a
     * stop must hold (CASL, CAN-SPAM). Signed relative to the host, so a proxy's scheme or host can't break it.
     */
    public static function url(string $sender, string $address, int|string|null $workspace = null): string
    {
        $scope = self::scope($sender, $workspace);

        return MailUrl::to(URL::signedRoute(self::ROUTE, array_filter(['sender' => $scope['sender'], 'workspace' => $scope['workspace'], 'address' => self::normal($address)], fn (string $value): bool => $value !== ''), absolute: false));
    }

    /**
     * Stops that sender's guest and commercial mail to `$address` (a workspace's or the stop scope's under any From address; else the platform's for that
     * From address): the stop link's POST, `kit:mail:suppress` for a request that reached the support address, or the host (a provider's bounce,
     * `SOURCE_PROVIDER`). True when the stop is new, which fires MailSuppressed with `$source` once the transaction commits (at once outside one; never when
     * it rolls back); a stop already there changes nothing.
     */
    public static function suppress(string $sender, string $address, int|string|null $workspace = null, string $source = self::SOURCE_APP, ?int $actorId = null): bool
    {
        $source = self::source($source);
        $scope = self::scope($sender, $workspace);
        // A workspace (or the stop scope) with a stop for the address under another From address has this one: nothing is recorded and nothing fires.
        $added = ! ($scope['workspace'] !== '' && self::match($scope, $address)->exists()) && DB::table(self::TABLE)->insertOrIgnore([...$scope, 'address' => self::normal($address), 'created_at' => now()]) > 0;
        if ($added) {
            // After the commit (at once outside a transaction): a listener that syncs a provider never acts on a stop that a failed write rolled back.
            $event = new MailSuppressed($scope['sender'], self::normal($address), $scope['workspace'] !== '' ? $scope['workspace'] : null, $source, $actorId);
            DB::afterCommit(fn () => event($event));
        }

        return $added;
    }

    /**
     * Removes that stop (a workspace's under every From address it was recorded for), so the sender's guest and commercial mail reaches `$address` again:
     * for a person who asked to get them again (Settings › Platform mail's "Send them again"), never on the sender's own say. True when a stop was removed,
     * which fires MailUnsuppressed with `$source` once the transaction commits (never when it rolls back); no stop, nothing fires.
     */
    public static function unsuppress(string $sender, string $address, int|string|null $workspace = null, string $source = self::SOURCE_APP, ?int $actorId = null): bool
    {
        $source = self::source($source);
        self::$migrated = self::$migrated || Schema::hasTable(self::TABLE);
        $scope = self::scope($sender, $workspace);
        $removed = self::$migrated && self::match($scope, $address)->delete() > 0;
        if ($removed) {
            // After the commit: a removal whose audit write fails rolls back, and no listener has lifted the address at the provider by then.
            $event = new MailUnsuppressed($scope['sender'], self::normal($address), $scope['workspace'] !== '' ? $scope['workspace'] : null, $source, $actorId);
            DB::afterCommit(fn () => event($event));
        }

        return $removed;
    }

    /**
     * Every stop `$address` holds, newest first, for an operator who looks it up (Settings › Platform mail).
     *
     * @return list<array{id: int, sender: string, workspace: ?string, created_at: ?string}>
     */
    public static function stops(string $address): array
    {
        self::$migrated = self::$migrated || Schema::hasTable(self::TABLE);
        if (! self::$migrated || self::normal($address) === '') {
            return [];
        }

        return DB::table(self::TABLE)->where('address', self::normal($address))->orderByDesc('created_at')->orderByDesc('id')->get(['id', 'sender', 'workspace', 'created_at'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'sender' => (string) $row->sender, 'workspace' => (string) $row->workspace !== '' ? (string) $row->workspace : null, 'created_at' => $row->created_at === null ? null : (string) $row->created_at])->all();
    }

    /** A source as the events carry it: trimmed, and never empty, so every stop and every removal says where it came from. */
    private static function source(string $source): string
    {
        $source = trim($source);
        if ($source === '' || mb_strlen($source) > 64) {
            throw new \InvalidArgumentException('A mail suppression source is a word of 1 to 64 characters, such as "'.self::SOURCE_PROVIDER.'".');
        }

        return $source;
    }

    /**
     * Whether `$address` stopped that sender: the same workspace, whatever its From address and name now; with no workspace, the host's stop scope, else
     * the same From address. A sender that can say so checks this before sending.
     */
    public static function suppressed(string $sender, string $address, int|string|null $workspace = null): bool
    {
        self::$migrated = self::$migrated || Schema::hasTable(self::TABLE);

        return self::$migrated && self::match(self::scope($sender, $workspace), $address)->exists();
    }

    /**
     * The stops that match: a workspace's (or the stop scope's) by it and the address alone, as the From it was recorded under may have changed since; the
     * platform's own by its From address and the address.
     *
     * @param  array{sender: string, workspace: string}  $scope
     */
    private static function match(array $scope, string $address): Builder
    {
        $query = DB::table(self::TABLE)->where('address', self::normal($address));
        if ($scope['workspace'] === '') {
            return $query->where('workspace', '')->where('sender', $scope['sender']);
        }
        if ($scope['workspace'] !== self::hostScope()) {
            return $query->where('workspace', $scope['workspace']);
        }

        // The host's scope also keeps each stop recorded for this From address before the host set it.
        return $query->where(fn (Builder $q) => $q->where('workspace', $scope['workspace'])->orWhere(fn (Builder $q) => $q->where('workspace', '')->where('sender', $scope['sender'])));
    }

    /**
     * The host's stop scope as stored, from `kit.mail.stop_scope`: one sender for all of a host's mail with no workspace (a single company that sends from
     * several From addresses, which its operator may change). Null when unset. Refuses one that can't be stored whole.
     */
    private static function hostScope(): ?string
    {
        $scope = trim((string) config('kit.mail.stop_scope'));
        if ($scope === '') {
            return null;
        }
        if (mb_strlen(self::HOST_SCOPE.$scope) > 64) {
            throw new \InvalidArgumentException('kit.mail.stop_scope is at most '.(64 - strlen(self::HOST_SCOPE)).' characters.');
        }

        return self::HOST_SCOPE.$scope;
    }

    /** @return array{sender: string, workspace: string} the From address and the workspace; with no workspace, the host's stop scope when it set one */
    private static function scope(string $sender, int|string|null $workspace): array
    {
        $workspace = trim((string) $workspace);

        return ['sender' => self::normal($sender), 'workspace' => $workspace !== '' ? $workspace : (self::hostScope() ?? '')];
    }

    /**
     * On MessageSending: a kit mail to a guest, or a commercial one, skips every To, Cc and Bcc address that stopped its sender, and is not sent (false cancels
     * it) only when nobody is left. A skip is never silent: it logs a notice and fires MailStopped. Account, requested and transactional mail is never skipped
     * (commercial mail is, whatever its recipient type). Then the stop placeholder becomes a link. When the message goes to exactly one address, it is signed for
     * that address and, when it is https, the message gets List-Unsubscribe (the signed link alone) and List-Unsubscribe-Post. Else, so no recipient can stop
     * another's mail, it is the support contact and there is no List-Unsubscribe.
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
        if (! $message->getHeaders()->has('List-Unsubscribe') && str_starts_with($url, 'https://')) {
            // RFC 2369 and 8058: only the signed link, which a client POSTs to in one click, and only over https. No `mailto:`: a request by mail reaches a
            // person at the support address, not the stop, so the client's button would seem to work and stop nothing.
            $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$url.'>');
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
            self::suppress($sender, $address, $workspace, self::SOURCE_LINK);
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
