<?php

namespace Tey\Kit\Features\Settings\Setup;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Audit;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Settings\Integrations\SessionUi\SettingFixes;
use Tey\Kit\Features\Workspaces\Operators;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * Settings → Setup and `workspace_setup_read`: every registered setup row, run now. Owners and admins (settings.write) see the workspace's rows; an
 * operator sees the app's rows too, since those describe the whole deployment. A row's check that throws is shown failing, never hidden.
 */
final class Setup
{
    /**
     * @param  bool  $appRows  false: the workspace's rows only, even for an operator (the dashboard's setup banner, which never runs the app's checks)
     * @return array{rows: list<SetupRow>, app_rows: bool}
     */
    public function read(Principal $principal, bool $appRows = true): array
    {
        $workspace = app(Access::class)->authorize($principal, 'settings.write');
        $operator = $appRows && Operators::allows(RequestMemo::user($principal->actorId));
        $rows = [];
        foreach (app(Registry::class)->setupRows() as $entry) {
            if ($entry['scope'] === 'app' && ! $operator) {
                continue;
            }
            $row = self::run($entry, (int) $workspace->getKey());
            if ($row !== null) {
                $fix = app(Registry::class)->setupFix($entry['key']);
                // The inline fix's verb, for a viewer who may use it; a form fix opens its modal, which session-ui routes.
                if ($fix !== null && $row->state !== 'ok' && ($fix['form'] === null || app(Registry::class)->adopts('session-ui')) && SettingFixes::allowed($principal, $fix['ability'])) {
                    $row->fixAction = SettingFixes::action($fix, $row->link);
                }
                $rows[] = $row;
            }
        }

        return ['rows' => $rows, 'app_rows' => $operator];
    }

    /**
     * The workspace rows named, run now in the current workspace, by key (Blockers, Suggestions). Not authorised here: the caller decides who sees them.
     * App rows are never run, and a key with no registered row, or whose check leaves it out, is absent.
     *
     * @param  list<string>  $keys
     * @return array<string, SetupRow>
     */
    public function only(array $keys): array
    {
        $workspace = (int) \Tey\Kit\Features\Workspaces\Workspaces::required()->getKey();
        $rows = [];
        foreach ($keys as $key) {
            $entry = app(Registry::class)->setupRowFor($key);
            if ($entry !== null && $entry['scope'] === 'workspace' && ($row = self::run($entry, $workspace)) !== null) {
                $rows[$key] = $row;
            }
        }

        return $rows;
    }

    /** @param  array{group: string, key: string, check: callable, scope: string, order: int}  $entry */
    private static function run(array $entry, int $workspace): ?SetupRow
    {
        // Each check in its own transaction (a savepoint inside the request's): on Postgres a failed query aborts the open transaction, and every
        // later row would fail with 25P02. Rolled back, the failure stays on its own row.
        try {
            $row = DB::transaction(fn () => ($entry['check'])());
        } catch (\Throwable $error) {
            $row = SetupRow::of($entry['key'], 'failing', 'The check failed ('.class_basename($error).').');
        }
        if ($row === null) {
            return null;
        }
        if ($row->link !== null && ! preg_match('#\Ahttps?://#', $row->link['url'])) {
            $row->link['url'] = WorkspaceUrl::to($workspace, $row->link['url'], 'settings');
        }

        return $row->placed($entry['key'], $entry['group']);
    }

    /** Sends a short test mail to the viewer through the app's mailer, and returns the address. */
    public function sendTest(Principal $principal): string
    {
        $workspace = app(Access::class)->authorize($principal, 'settings.write');
        $user = RequestMemo::user($principal->actorId) ?? throw new RuntimeException('permission_denied');
        $address = (string) $user->email;
        Notification::route('mail', $address)->notifyNow(new SetupTestMail);
        app(Audit::class)->write($principal->actorId, (int) $workspace->getKey(), 'workspace.setup.test_mail', []);

        return $address;
    }
}
