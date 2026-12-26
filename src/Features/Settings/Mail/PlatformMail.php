<?php

namespace Tey\Kit\Features\Settings\Mail;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Workspaces\AdoptableTables;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Mail\MailSuppressions;

/**
 * The platform's mail footer, set by its operators (Settings › Platform mail): the mailing address and the credit line at the foot of platform mail, over
 * `kit.brand`'s `postal_address` and `mail_credit`. Both print as plain text; outside private mode a saved credit line must contain the legal name. One row in the settings table (group `kit`); an empty field keeps config's. Nothing saved, mail reads as
 * configured. Brand::mailBrand() reads it (through FluentMailMessage::platformFooterUsing()) for every mail it renders, so a save reaches a long-running worker's next mail.
 */
final class PlatformMail
{
    /** What save() takes. */
    public const FIELDS = ['mailing_address', 'credit_text'];

    /** Who may read and save it: the platform's operators (WorkspacesProvider's Gate, Operators::allows()). */
    public const ABILITY = 'concierge.manage-tenants';

    private const ROW = ['group' => 'kit', 'name' => 'mail.platform'];

    private static ?bool $migrated = null;

    /** @return array{mailing_address: ?string, credit_text: ?string} the saved values, null where nothing is saved */
    public static function saved(): array
    {
        $empty = array_fill_keys(self::FIELDS, null);

        return array_map(fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? $value : null, array_intersect_key(self::stored(), $empty) + $empty);
    }

    /**
     * What kit:preflight warns about in the saved row, saved by an earlier release: a credit link (`credit_url`), which mail no longer shows, and a credit line that leaves
     * out the legal name, which refuses every platform mail in production. Both are fixed by saving the page again.
     *
     * @return list<string>
     */
    public static function upgradeWarnings(): array
    {
        $stored = self::stored();
        $legal = self::defaults()['legal_name'];
        $credit = is_string($stored['credit_text'] ?? null) ? trim($stored['credit_text']) : '';

        return array_values(array_filter([
            is_string($stored['credit_url'] ?? null) && trim($stored['credit_url']) !== '' ? 'Settings › Platform mail has a saved credit link ('.trim($stored['credit_url']).'), which mail no longer shows: the credit is plain text. Save the page again to clear it.' : null,
            $credit !== '' && $legal !== '' && ! str_contains($credit, $legal) ? 'Settings › Platform mail\'s saved credit line "'.$credit.'" leaves out the legal name "'.$legal.'", so platform mail is refused in production. Name it in the line, or clear the line to use the default credit.' : null,
        ]));
    }

    /** @return array<string, mixed> the saved row as stored, every key it holds; empty when nothing is saved */
    private static function stored(): array
    {
        // Before the settings table exists, nothing is saved: mail reads as configured rather than failing.
        self::$migrated ??= Schema::hasTable(AdoptableTables::settingsTable());
        $payload = self::$migrated ? DB::table(AdoptableTables::settingsTable())->where('group', self::ROW['group'])->where('name', self::ROW['name'])->value('payload') : null;
        $values = is_string($payload) ? json_decode($payload, true) : null;

        return is_array($values) ? $values : [];
    }

    /** Whether the person may read and save the platform's mail footer. */
    public static function allows(Principal $principal): bool
    {
        $user = RequestMemo::user($principal->actorId);

        return $user !== null && Gate::forUser($user)->allows(self::ABILITY);
    }

    /**
     * Saves the operator's values; an empty one goes back to config's. Refuses anyone but an operator (`permission_denied`).
     *
     * @param  array<string, mixed>  $input
     * @return array{mailing_address: ?string, credit_text: ?string}
     */
    public function save(Principal $principal, array $input): array
    {
        if (array_diff(array_keys($input), self::FIELDS) !== []) {
            throw new RuntimeException('unknown_arguments');
        }
        if (! self::allows($principal)) {
            throw new RuntimeException('permission_denied');
        }
        $legal = self::defaults()['legal_name'];
        $data = Validator::make($input, [
            'mailing_address' => ['nullable', 'string', 'max:500'],
            'credit_text' => ['nullable', 'string', 'max:100', 'not_regex:/[\r\n]/', function (string $attribute, mixed $value, Closure $fail) use ($legal): void {
                if ($legal !== '' && is_string($value) && ! str_contains($value, $legal)) {
                    $fail('Name '.$legal.' in the credit line: it is who sends the mail.');
                }
            }],
        ], [
            'credit_text.not_regex' => 'Keep the credit line to one line.',
        ])->validate();
        $values = array_map(fn (mixed $value): ?string => filled($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : null, array_intersect_key($data + array_fill_keys(self::FIELDS, null), array_flip(self::FIELDS)));
        DB::table(AdoptableTables::settingsTable())->upsert([[...self::ROW, 'locked' => false, 'payload' => json_encode($values, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]], ['group', 'name'], ['payload', 'updated_at']);
        app(Audit::class)->write($principal->actorId, (int) Workspaces::required()->getKey(), 'platform.mail.updated', ['fields' => array_keys(array_filter($values, fn (?string $value): bool => $value !== null))]);

        return self::saved();
    }

    /** What sendAgain() takes. */
    public const SEND_AGAIN_FIELDS = ['address', 'sender', 'workspace'];

    /**
     * The "Stop these emails" stops an address holds, for an operator who looks it up because the person asked to get those emails again. Refuses anyone
     * but an operator (`permission_denied`); an address that is not one lists nothing.
     *
     * @return list<array{id: int, sender: string, workspace: ?string, created_at: ?string}>
     */
    public static function stops(Principal $principal, string $address): array
    {
        if (! self::allows($principal)) {
            throw new RuntimeException('permission_denied');
        }

        return filter_var(trim($address), FILTER_VALIDATE_EMAIL) === false ? [] : MailSuppressions::stops($address);
    }

    /**
     * "Send them again": removes one stop, so that sender's guest and commercial mail reaches the address again, for a person who asked an operator for it. Refuses
     * anyone but an operator (`permission_denied`), and a stop that isn't there (`suppression_not_found`), so a removal is never recorded for nothing. Recorded in
     * the audit log (`platform.mail.unsuppressed`) and fired as MailUnsuppressed with the staff source and the operator.
     *
     * @param  array<string, mixed>  $input  `address`, `sender` and `workspace` (null or '' for the platform's own mail), as stops() lists them
     */
    public function sendAgain(Principal $principal, array $input): void
    {
        if (array_diff(array_keys($input), self::SEND_AGAIN_FIELDS) !== []) {
            throw new RuntimeException('unknown_arguments');
        }
        if (! self::allows($principal)) {
            throw new RuntimeException('permission_denied');
        }
        $data = Validator::make($input, [
            'address' => ['required', 'string', 'email', 'max:254'],
            'sender' => ['required', 'string', 'email', 'max:254'],
            'workspace' => ['nullable', 'string', 'max:64'],
        ])->validate();
        $workspace = filled($data['workspace'] ?? null) ? (string) $data['workspace'] : null;
        DB::transaction(function () use ($principal, $data, $workspace): void {
            if (! MailSuppressions::unsuppress($data['sender'], $data['address'], $workspace, MailSuppressions::SOURCE_STAFF, $principal->actorId)) {
                throw new RuntimeException('suppression_not_found');
            }
            app(Audit::class)->write($principal->actorId, (int) Workspaces::required()->getKey(), 'platform.mail.unsuppressed', ['sender' => mb_strtolower(trim($data['sender'])), 'address' => mb_strtolower(trim($data['address'])), 'workspace' => $workspace]);
        });
    }

    /**
     * What an empty field falls back to, for the page's placeholders and preview: `kit.brand`'s credit, postal address and support contact as the footer
     * prints them (empty when private mode leaves them out), and the legal name a saved credit line must contain (empty when it need not).
     *
     * @return array{credit: string, mailing_address: string, contact: string, legal_name: string}
     */
    public static function defaults(): array
    {
        $brand = (array) config('mail.brand', []);

        return [
            'credit' => trim((string) ($brand['mail_credit'] ?? '')),
            'mailing_address' => trim((string) ($brand['address'] ?? '')),
            'contact' => trim((string) ($brand['contact'] ?? '')),
            'legal_name' => trim((string) ($brand['legal_name'] ?? '')),
        ];
    }
}
