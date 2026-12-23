<?php

namespace Tey\Kit\Features\Settings\Mail;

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

/**
 * The platform's mail footer, set by its operators (Settings › Platform mail): the mailing address and the credit line at the foot of platform mail, over
 * `kit.brand`'s `postal_address` and credit. One row in the settings table (group `kit`); an empty field keeps config's. Nothing saved, mail reads as
 * configured. Brand::mailBrand() reads it (through FluentMailMessage::platformFooterUsing()) for every mail it renders, so a save reaches a long-running worker's next mail.
 */
final class PlatformMail
{
    /** What save() takes. */
    public const FIELDS = ['mailing_address', 'credit_text', 'credit_url'];

    /** Who may read and save it: the platform's operators (WorkspacesProvider's Gate, Operators::allows()). */
    public const ABILITY = 'concierge.manage-tenants';

    private const ROW = ['group' => 'kit', 'name' => 'mail.platform'];

    private static ?bool $migrated = null;

    /** @return array{mailing_address: ?string, credit_text: ?string, credit_url: ?string} the saved values, null where nothing is saved */
    public static function saved(): array
    {
        $empty = array_fill_keys(self::FIELDS, null);
        // Before the settings table exists, nothing is saved: mail reads as configured rather than failing.
        self::$migrated ??= Schema::hasTable(AdoptableTables::settingsTable());
        $payload = self::$migrated ? DB::table(AdoptableTables::settingsTable())->where('group', self::ROW['group'])->where('name', self::ROW['name'])->value('payload') : null;
        $values = is_string($payload) ? json_decode($payload, true) : null;
        if (! is_array($values)) {
            return $empty;
        }

        return array_map(fn (mixed $value): ?string => is_string($value) && trim($value) !== '' ? $value : null, array_intersect_key($values, $empty) + $empty);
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
     * @return array{mailing_address: ?string, credit_text: ?string, credit_url: ?string}
     */
    public function save(Principal $principal, array $input): array
    {
        if (array_diff(array_keys($input), self::FIELDS) !== []) {
            throw new RuntimeException('unknown_arguments');
        }
        if (! self::allows($principal)) {
            throw new RuntimeException('permission_denied');
        }
        $data = Validator::make($input, [
            'mailing_address' => ['nullable', 'string', 'max:500'],
            'credit_text' => ['nullable', 'required_with:credit_url', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'credit_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
        ], [
            'credit_text.required_with' => 'Add the credit line to link it.',
            'credit_text.not_regex' => 'Keep the credit line to one line.',
        ])->validate();
        $values = array_map(fn (mixed $value): ?string => filled($value) ? trim(str_replace("\r\n", "\n", (string) $value)) : null, array_intersect_key($data + array_fill_keys(self::FIELDS, null), array_flip(self::FIELDS)));
        DB::table(AdoptableTables::settingsTable())->upsert([[...self::ROW, 'locked' => false, 'payload' => json_encode($values, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]], ['group', 'name'], ['payload', 'updated_at']);
        app(Audit::class)->write($principal->actorId, (int) Workspaces::required()->getKey(), 'platform.mail.updated', ['fields' => array_keys(array_filter($values, fn (?string $value): bool => $value !== null))]);

        return self::saved();
    }

    /**
     * What an empty field falls back to, for the page's placeholders and preview: the footer's first line, and `kit.brand`'s credit, postal address and
     * support address as they print (empty when private mode leaves them out).
     *
     * @return array{identity: string, credit: string, mailing_address: string, contact: string}
     */
    public static function defaults(): array
    {
        $brand = (array) config('mail.brand', []);
        $legal = trim((string) ($brand['legal_name'] ?? ''));
        $for = trim((string) config('kit.brand.credit_for'));

        return [
            'identity' => (string) ($brand['footer_identity'] ?? config('app.name')),
            'credit' => $legal === '' ? '' : trim(($brand['credit'] ?? 'Built by').' '.$legal).($for === '' ? '' : ', for '.$for),
            'mailing_address' => trim((string) ($brand['address'] ?? '')),
            'contact' => trim((string) ($brand['contact'] ?? '')),
        ];
    }
}
