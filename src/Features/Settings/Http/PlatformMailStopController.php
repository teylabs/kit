<?php

namespace Tey\Kit\Features\Settings\Http;

use Illuminate\Http\Request;
use Tey\Kit\Features\Core\Http\OperationForm;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Core\Toast;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\Settings\Mail\PlatformMail;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/** Settings › Platform mail's Send them again: an operator removes one "Stop these emails" stop for a person who asked for those emails again. Anyone else gets a 404. */
#[AuthorizedBy(PlatformMail::class)]
class PlatformMailStopController
{
    /** The session key the looked-up address is flashed under for the page Send them again returns to. */
    public const LOOKUP = 'kit.platform-mail.lookup';

    /** Removes one stop (PlatformMail::sendAgain()), then back to the same lookup. The address, sender and workspace come in the form body, never the URL. */
    public function destroy(Request $request, int $workspace): mixed
    {
        $user = $request->user();
        abort_unless(Users::is($user), 401);
        $principal = new Principal((int) $user->getKey());
        abort_unless(PlatformMail::allows($principal), 404);
        // A page visit sends only the fields the action names; a JSON caller keeps the operation's strictness (an argument it does not name is refused).
        $input = $request->expectsJson() && ! $request->header('X-Inertia') ? $request->except(['_token', '_method']) : $request->only(PlatformMail::SEND_AGAIN_FIELDS);
        OperationForm::run($request, fn () => Workspaces::run($workspace, function () use ($principal, $input): void {
            app(PlatformMail::class)->sendAgain($principal, $input);
        }), ['suppression_not_found' => 'address']);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['removed' => true]);
        }
        Toast::success('They’ll get these emails again.')->from('send-again');

        return redirect(WorkspaceUrl::to($workspace, 'settings/platform-mail', 'settings'))->with(self::LOOKUP, (string) $request->input('address', ''));
    }
}
