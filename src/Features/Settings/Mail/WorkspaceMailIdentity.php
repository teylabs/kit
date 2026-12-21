<?php

namespace Tey\Kit\Features\Settings\Mail;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Settings\Data\MailIdentityView;
use Tey\Kit\Features\Workspaces\AdoptableTables;
use Tey\Kit\Features\Workspaces\Rls;
use Tey\Kit\Features\Workspaces\Workspaces;
use Throwable;

/**
 * Workspace mail identity: who a workspace's mail says it is from, which address it goes from, and where replies go.
 *
 * - Sender name: the workspace's name unless set.
 * - From: the platform address, or `<local>@<domain>` once the workspace's own domain is verified at the provider. Until then mail keeps
 *   the platform address (with the workspace's sender name), so a pending or failed domain never stops mail. The domain is stored as the
 *   provider holds it: `send.<domain>` for the `domain` mode, or the domain itself when the save chose `root`. Both are stored as `domain`,
 *   so a row's mode is read from its prefix and an existing `send.` row keeps its subdomain until someone saves another choice.
 * - Reply-To: the member who sent the mail (`member`, falling back to the platform's reply-to when a mail has no sender), the platform's fixed
 *   reply-to address (`fixed`), or an address the workspace sets (`custom`).
 *
 * - Shared domain: with `kit.mail_identity.shared_domain` set (a domain the platform verified once at the provider), a workspace without a verified
 *   domain of its own sends from `<local>@<shared domain>` in place of the platform address. The local part is the workspace's slug until its first
 *   mail goes from there, then kept (`shared_local`), so a later slug change never moves the address. A kept local part is reserved: a workspace whose
 *   slug spells another's kept local part sends from the platform address. The re-check reads the domain at the provider;
 *   once it has said the domain is not verified, mail keeps the platform address until it says verified again.
 *
 * `resolve()` is the one place every FluentMailMessage reads it from (see SettingsProvider). Its `mode` says which address it chose: `domain` (the
 * workspace's own verified domain), `shared` or `platform`.
 */
final class WorkspaceMailIdentity
{
    private const TABLE = 'workspace_mail_identities';

    /** The local parts kept on the shared domain, one row each (see reserved()). */
    private const RESERVED = 'shared_mail_locals';

    /** The shared domain's state at the provider, one row in the settings table: `{domain, id, status, records, checked_at, added_at}`. */
    private const SHARED = ['group' => 'kit', 'name' => 'mail_identity.shared_domain'];

    private static ?bool $migrated = null;

    private static ?bool $sharedLocal = null;

    private static ?bool $reservations = null;

    public function read(Principal $principal): MailIdentityView
    {
        app(Access::class)->authorize($principal, 'settings.read');

        return self::view();
    }

    /** @param  array<string, mixed>  $input */
    public function update(Principal $principal, array $input): MailIdentityView
    {
        if (array_diff(array_keys($input), ['sender_name', 'from_mode', 'domain', 'from_local', 'reply_to_mode', 'reply_to_address', 'expected_version']) !== []) {
            throw new RuntimeException('unknown_arguments');
        }
        $data = Validator::make($input, [
            'sender_name' => ['nullable', 'string', 'max:120', 'not_regex:/[\r\n<>"]/'],
            'from_mode' => ['required', 'in:platform,domain,root'],
            'domain' => ['nullable', 'required_if:from_mode,domain,root', 'string', 'max:200', 'regex:/^(?!-)(?:[a-z0-9-]{1,63}(?<!-)\.)+[a-z]{2,63}$/i'],
            'from_local' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9._+-]*$/i'],
            'reply_to_mode' => ['required', 'in:member,fixed,custom'],
            'reply_to_address' => ['nullable', 'required_if:reply_to_mode,custom', 'email:rfc', 'max:254'],
            'expected_version' => ['required', 'integer', 'min:1'],
        ])->validate();
        // `root` sends from the domain itself; a send. domain there would read back as the subdomain mode, so it is refused rather than guessed.
        if ($data['from_mode'] === 'root' && preg_match('/^send\./i', (string) $data['domain'])) {
            throw ValidationException::withMessages(['domain' => 'Enter the domain itself, without send., or choose the send. subdomain under Advanced.']);
        }
        $workspace = app(Access::class)->authorize($principal, 'settings.write');
        // The domain the provider holds: under send. for `domain`, so the root domain's mail setup is untouched; the domain itself for `root`.
        $domain = match ($data['from_mode']) {
            'domain' => 'send.'.preg_replace('/^send\./i', '', strtolower((string) $data['domain'])),
            'root' => strtolower((string) $data['domain']),
            default => null,
        };
        $current = DB::table(self::TABLE)->where('workspace_id', $workspace->getKey())->first();
        if ((int) ($current->version ?? 1) !== (int) $data['expected_version']) {
            throw new RuntimeException('stale_mail_identity');
        }
        $provider = [];
        if ($domain !== null && $domain !== ($current->domain ?? null)) {
            // A new domain is created at the provider first, so the page can show its DNS records. The provider is outside the transaction:
            // if the save then loses a race, the domain exists unused at the provider, which is harmless and is reused on the next save.
            try {
                $created = app(SendingDomains::class)->create($domain);
            } catch (RuntimeException $error) {
                throw ValidationException::withMessages(['domain' => self::providerMessage($error, 'The mail provider could not add this domain.', 'The mail provider could not add this domain. Try again later.')]);
            }
            $provider = ['provider_domain_id' => $created['id'], 'domain_status' => $created['status'], 'dns_records' => json_encode($created['records'], JSON_THROW_ON_ERROR), 'checked_at' => now(), 'domain_added_at' => now()];
        }

        DB::transaction(function () use ($workspace, $data, $domain, $provider, $principal): void {
            $locked = DB::table(self::TABLE)->where('workspace_id', $workspace->getKey())->lockForUpdate()->first();
            if ((int) ($locked->version ?? 1) !== (int) $data['expected_version']) {
                throw new RuntimeException('stale_mail_identity');
            }
            $values = [
                'sender_name' => filled($data['sender_name'] ?? null) ? trim((string) $data['sender_name']) : null,
                // `root` is stored as `domain` with the bare domain: the stored modes stay platform and domain.
                'from_mode' => $data['from_mode'] === 'root' ? 'domain' : $data['from_mode'],
                'from_local' => strtolower((string) ($data['from_local'] ?? '')) ?: 'hello',
                'reply_to_mode' => $data['reply_to_mode'],
                'reply_to_address' => $data['reply_to_mode'] === 'custom' ? $data['reply_to_address'] : null,
                'version' => (int) $data['expected_version'] + 1,
                'updated_at' => now(),
            ];
            // Switching back to the platform address keeps the domain and its status, so switching again does not create it twice.
            if ($domain !== null) {
                $values['domain'] = $domain;
            }
            $values += $provider;
            DB::table(self::TABLE)->updateOrInsert(['workspace_id' => $workspace->getKey()], $locked ? $values : $values + ['created_at' => now()]);
            app(Audit::class)->write($principal->actorId, (int) $workspace->getKey(), 'workspace.mail_identity.updated', ['fields' => array_keys($values)]);
        });

        return self::view();
    }

    /** "Check now": asks the provider to verify the workspace's domain and records what it says. */
    public function check(Principal $principal): MailIdentityView
    {
        $workspace = app(Access::class)->authorize($principal, 'settings.write');
        $row = DB::table(self::TABLE)->where('workspace_id', $workspace->getKey())->first();
        if ($row === null || $row->domain === null) {
            throw ValidationException::withMessages(['domain' => 'Add a domain before checking it.']);
        }
        try {
            self::recheck($row);
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages(['domain' => self::providerMessage($error, 'The mail provider could not check this domain.', 'The mail provider could not be reached. Try again later.')]);
        }

        return self::view();
    }

    /**
     * Asks the provider about one stored domain and records what it says (Check now, and the background re-check). Dispatches SendingDomainVerified
     * when this check is the one that saw it verified. Throws the provider's RuntimeException.
     */
    public static function recheck(object $row): string
    {
        $domain = $row->provider_domain_id ? app(SendingDomains::class)->check($row->provider_domain_id) : app(SendingDomains::class)->create($row->domain);
        $stored = DB::table(self::TABLE)->where('workspace_id', $row->workspace_id)->where('domain', $row->domain);
        (clone $stored)->update([
            'provider_domain_id' => $domain['id'] ?: $row->provider_domain_id,
            'dns_records' => json_encode($domain['records'], JSON_THROW_ON_ERROR),
            'checked_at' => now(),
            'updated_at' => now(),
        ]);
        // The move to verified is claimed in one conditional update, so of a Check now and a re-check racing, only one sends the event.
        if ($domain['status'] === 'verified') {
            if ((clone $stored)->where('domain_status', '!=', 'verified')->update(['domain_status' => 'verified']) === 1) {
                event(new SendingDomainVerified((int) $row->workspace_id, (string) $row->domain));
            }
        } else {
            (clone $stored)->update(['domain_status' => $domain['status']]);
        }

        return $domain['status'];
    }

    /** The provider's reason when it gave one, else the generic "Try again later". */
    private static function providerMessage(RuntimeException $error, string $lead, string $generic): string
    {
        $reason = $error instanceof MailDomainUnavailable ? $error->reason : null;

        return $reason !== null ? $lead.' The provider said: '.$reason : $generic;
    }

    /**
     * The identity mail from the current workspace uses, or null outside a workspace (account mail keeps the platform's identity).
     *
     * @param  object|null  $sender  the member the mail is sent on behalf of, for a `member` reply-to
     * @return array{mode: 'domain'|'shared'|'platform', from: array{address: string, name: string}, reply_to: array{address: string, name: ?string}|null}|null
     */
    public static function resolve(?object $sender = null): ?array
    {
        $workspace = Workspaces::current();
        if ($workspace === null) {
            return null;
        }
        // Before the app runs the kit's migration, mail keeps working with the defaults rather than failing on a missing table.
        self::$migrated ??= Schema::hasTable(self::TABLE);
        $row = self::$migrated ? DB::table(self::TABLE)->where('workspace_id', $workspace->getKey())->first() : null;
        $name = (string) ($row->sender_name ?? '') ?: (string) $workspace->name;
        $replyTo = match ($row->reply_to_mode ?? 'member') {
            'custom' => filled($row->reply_to_address ?? null) ? ['address' => (string) $row->reply_to_address, 'name' => $name] : self::platformReplyTo(),
            'fixed' => self::platformReplyTo(),
            default => filled($sender->email ?? null) ? ['address' => (string) $sender->email, 'name' => filled($sender->name ?? null) ? (string) $sender->name : null] : self::platformReplyTo(),
        };

        [$mode, $address] = self::from($row, (string) $workspace->slug);

        return ['mode' => $mode, 'from' => ['address' => $address, 'name' => $name], 'reply_to' => $replyTo];
    }

    private static function view(): MailIdentityView
    {
        $workspace = Workspaces::required();
        $row = DB::table(self::TABLE)->where('workspace_id', $workspace->getKey())->first();

        $records = $row && $row->dns_records ? json_decode((string) $row->dns_records, true, flags: JSON_THROW_ON_ERROR) : [];

        return new MailIdentityView(
            (int) $workspace->getKey(),
            $row->sender_name ?? null,
            (string) $workspace->name,
            (string) ($row->from_mode ?? 'platform'),
            $row->domain ?? null,
            (string) ($row->from_local ?? 'hello'),
            (string) ($row->domain_status ?? 'none'),
            $records,
            $row && $row->checked_at ? (string) $row->checked_at : null,
            (string) ($row->reply_to_mode ?? 'member'),
            $row->reply_to_address ?? null,
            (string) config('mail.from.address'),
            config('mail.reply_to.address') ? (string) config('mail.reply_to.address') : null,
            self::from($row, (string) $workspace->slug)[1],
            (int) ($row->version ?? 1),
            filled($row->domain ?? null) ? app(DnsHosts::class)->guide((string) $row->domain, $records) : null,
        );
    }

    /** @return array{0: 'domain'|'shared'|'platform', 1: string} the mode and the From address */
    private static function from(?object $row, string $slug): array
    {
        if ($row !== null && $row->from_mode === 'domain' && $row->domain_status === 'verified' && filled($row->domain)) {
            return ['domain', $row->from_local.'@'.$row->domain];
        }
        $shared = self::sharedDomain();
        $kept = (string) ($row->shared_local ?? '');
        $local = $kept ?: strtolower($slug);
        // A slug that spells a local part another workspace kept fails closed to the platform address: no workspace sends as another.
        if ($shared === null || $local === '' || ($kept === '' && self::reserved($local))) {
            return ['platform', (string) config('mail.from.address')];
        }

        return ['shared', $local.'@'.$shared];
    }

    /**
     * Whether a workspace kept `$local` on the shared domain. Read from `shared_mail_locals`, which holds the local parts and no workspace, so under
     * row-level security it sees every workspace's reservation and no other workspace's row. Before its migration runs nothing can be checked: true.
     */
    private static function reserved(string $local): bool
    {
        self::$reservations ??= Schema::hasTable(self::RESERVED);

        return ! self::$reservations || DB::table(self::RESERVED)->where('local', $local)->exists();
    }

    /**
     * The configured shared domain while mail may go from it: before any check has read it (as it was before the kit checked it), and while the
     * provider says verified. Null when unset, or when the last check said pending or failed.
     */
    private static function sharedDomain(): ?string
    {
        $domain = strtolower(trim((string) config('kit.mail_identity.shared_domain', '')));
        if ($domain === '') {
            return null;
        }
        $state = self::sharedState($domain);

        return $state === null || $state['status'] === 'verified' ? $domain : null;
    }

    /**
     * The shared domain's last state at the provider, or null when none was read for this domain (a changed domain starts again).
     *
     * @return array{domain: string, id: string, status: string, records: list<array<string, mixed>>, checked_at: ?string, added_at: string}|null
     */
    public static function sharedState(?string $domain = null): ?array
    {
        $domain ??= strtolower(trim((string) config('kit.mail_identity.shared_domain', '')));
        // The settings table comes before this one in the settings feature's migrations.
        self::$migrated ??= Schema::hasTable(self::TABLE);
        if ($domain === '' || ! self::$migrated) {
            return null;
        }
        $payload = DB::table(AdoptableTables::settingsTable())->where('group', self::SHARED['group'])->where('name', self::SHARED['name'])->value('payload');
        $state = $payload === null ? null : json_decode((string) $payload, true);

        return is_array($state) && ($state['domain'] ?? null) === $domain ? $state : null;
    }

    /**
     * Reads the shared domain at the provider (the background re-check) and records it: by its id (the stored one, else `kit.mail_identity.shared_domain_id`
     * for a domain already in the provider's account), else by adding it there first. A configured id the kit already recorded for another domain is
     * ignored, so a changed domain never inherits the last one's state. The domain is read first (SendingDomainLookup, no verify) and asked to verify
     * only while it isn't verified, keeping the read when the provider refuses to verify yet. Throws the provider's RuntimeException on a failed read,
     * leaving the state as it was.
     *
     * @return array{domain: string, id: string, status: string, records: list<array<string, mixed>>, checked_at: ?string, added_at: string}|null null with no shared domain
     */
    public static function recheckShared(): ?array
    {
        $domain = strtolower(trim((string) config('kit.mail_identity.shared_domain', '')));
        if ($domain === '') {
            return null;
        }
        $state = self::sharedState($domain);
        $configured = trim((string) config('kit.mail_identity.shared_domain_id', ''));
        $last = json_decode((string) DB::table(AdoptableTables::settingsTable())->where('group', self::SHARED['group'])->where('name', self::SHARED['name'])->value('payload'), true);
        if (is_array($last) && ($last['id'] ?? null) === $configured && ($last['domain'] ?? null) !== $domain) {
            $configured = '';
        }
        $id = (string) ($state['id'] ?? '') ?: $configured;
        $read = $id !== '' ? SendingDomainLookup::read($id) : app(SendingDomains::class)->create($domain);
        // Without find(), the read above was already check(): no second verify.
        if ($id !== '' && $read['status'] !== 'verified' && app(SendingDomains::class) instanceof FindsSendingDomains) {
            try {
                $read = app(SendingDomains::class)->check($id);
            } catch (RuntimeException) {
                // Resend refuses to verify while DNS is pending: the read above stands, with its records.
            }
        }
        $state = ['domain' => $domain, 'id' => $read['id'] ?: $id, 'status' => $read['status'], 'records' => $read['records'], 'checked_at' => now()->toDateTimeString(), 'added_at' => $state['added_at'] ?? now()->toDateTimeString()];
        DB::table(AdoptableTables::settingsTable())->upsert([['group' => self::SHARED['group'], 'name' => self::SHARED['name'], 'locked' => false, 'payload' => json_encode($state, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]], ['group', 'name'], ['payload', 'updated_at']);

        return $state;
    }

    /**
     * Before a mail goes (MessageSending): inside a workspace, a From on the shared domain goes only from that workspace's own address, its kept local
     * part, or its slug's when it kept none and claims it here, before the mail goes. Any other local part on the shared domain (another workspace's,
     * one no workspace kept, or the workspace's own from before a rename) goes from the platform address, under the same name. The configured domain
     * counts whatever the provider last said of it, so a mail resolved while it was verified is checked after it is not.
     */
    public static function guard(MessageSending $event): void
    {
        $workspace = Workspaces::current();
        $from = $event->message->getFrom()[0] ?? null;
        $shared = $workspace === null || $from === null ? '' : strtolower(trim((string) config('kit.mail_identity.shared_domain', '')));
        if ($shared === '' || ! str_ends_with(strtolower($from->getAddress()), '@'.$shared)) {
            return;
        }
        if (! self::claim($workspace, strstr(strtolower($from->getAddress()), '@', true))) {
            $event->message->from(new Address((string) config('mail.from.address'), $from->getName()));
        }
    }

    /**
     * Whether the workspace may send from `$local` on the shared domain. A slug's local part is kept by inserting its reservation, in one transaction
     * with the workspace's row, so of two mails racing for one local part only the workspace that inserted it sends from it, and its reservation is
     * written before its mail goes. Before the migrations run, or when the write fails (reported), nothing is kept and the mail fails closed.
     */
    private static function claim(object $workspace, string $local): bool
    {
        self::$migrated ??= Schema::hasTable(self::TABLE);
        self::$reservations ??= Schema::hasTable(self::RESERVED);
        if (! self::$migrated || ! self::$reservations || ! (self::$sharedLocal ??= Schema::hasColumn(self::TABLE, 'shared_local'))) {
            return false;
        }
        $id = $workspace->getKey();
        $kept = (string) DB::table(self::TABLE)->where('workspace_id', $id)->value('shared_local');
        if ($kept !== '' || $local !== strtolower((string) $workspace->slug)) {
            return $kept === $local;
        }
        // Inside a transaction (a request's or job's RLS transaction, or the app's own) the keep would only be a savepoint, undone if that
        // transaction rolls back after the mail went. It commits on a connection of its own instead, before the mail goes, with the same workspace
        // id set for its transaction only. It waits at most 5 seconds on a row the outer transaction holds, then fails closed.
        $db = DB::connection();
        // PostgreSQL only: another SQLite connection is another database (in memory) or waits on the outer write lock (a file).
        $side = $db->transactionLevel() > 0 && $db->getDriverName() === 'pgsql' ? $db->getName().'_kit_mail_claim' : null;
        try {
            if ($side !== null) {
                $db = DB::connectUsing($side, $db->getConfig(), true);
            }

            return $db->transaction(function () use ($db, $id, $local): bool {
                if ($db->getDriverName() === 'pgsql') {
                    $db->statement("set local lock_timeout = '5s'");
                    if (Rls::enabled()) {
                        $db->select('select set_config(?, ?, true)', [Rls::SETTING, (string) $id]);
                    }
                }
                if ($db->table(self::RESERVED)->insertOrIgnore(['local' => $local, 'created_at' => now()]) === 1) {
                    $db->table(self::TABLE)->insertOrIgnore(['workspace_id' => $id, 'shared_local' => $local, 'created_at' => now(), 'updated_at' => now()]);
                    $db->table(self::TABLE)->where('workspace_id', $id)->whereNull('shared_local')->update(['shared_local' => $local, 'updated_at' => now()]);
                }

                // Taken already: by this workspace's own mail a moment ago (the insert waited for it), or by another workspace.
                return $db->table(self::TABLE)->where('workspace_id', $id)->value('shared_local') === $local;
            });
        } catch (Throwable $error) {
            report($error);

            return false;
        } finally {
            if ($side !== null) {
                DB::purge($side);
            }
        }
    }

    /** @return array{address: string, name: ?string}|null */
    private static function platformReplyTo(): ?array
    {
        $address = config('mail.reply_to.address');

        return filled($address) ? ['address' => (string) $address, 'name' => config('mail.reply_to.name')] : null;
    }
}
