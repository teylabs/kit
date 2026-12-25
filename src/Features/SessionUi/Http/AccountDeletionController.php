<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\Deletions;
use Tey\Kit\Features\SessionUi\Operations\DeleteAccount;
use Tey\Kit\Features\SessionUi\ViewModels\DeleteAccountViewModel;

/** /me/delete: delete your account with your current password, refused while you own a workspace with other members, and by default (`kit.lifecycle.sole_owner`) one you are its only member of, which otherwise goes with it. Afterwards the session is signed out and invalidated. */
class AccountDeletionController
{
    public function show(Request $request): mixed
    {
        // Off unless the host turns it on (kit.lifecycle.account_delete): the page and the action do not exist.
        abort_unless(Deletions::enabled(Deletions::ACCOUNT), 404);
        $user = $request->user('web');
        abort_unless(Users::is($user), 401);

        $sole = DeleteAccount::soleWorkspaces($user);
        $unavailable = DeleteAccount::unavailable($sole);
        // What to do about it, as links under the refusal: Make owner in People for each workspace only they belong to, then the app's own.
        $actions = $unavailable === null ? [] : DeleteAccount::unavailableActions($user, $sole);

        return Inertia::render('Workspace/Account/Delete/Page', new DeleteAccountViewModel('Delete account', DeleteAccount::sharedWorkspaces($user), $sole, Deletions::enabled(Deletions::WORKSPACE), $unavailable, new Action('Delete account', '/me/delete', 'delete', destructive: true), Deletions::confirmsPassword(), $actions));
    }

    public function destroy(Request $request): mixed
    {
        // Off unless the host turns it on (kit.lifecycle.account_delete): the page and the action do not exist.
        abort_unless(Deletions::enabled(Deletions::ACCOUNT), 404);
        $password = $request->validate(['password' => [Deletions::confirmsPassword() ? 'required' : 'nullable', 'string', 'max:255']])['password'] ?? null;
        $user = $request->user('web');
        abort_unless(Users::is($user), 401);
        DeleteAccount::run($user, $password);
        // Deferred: closed now (sign-in refused, sessions and tokens revoked), purged by the host's job.
        $deferred = DeleteAccount::deferred();
        // Signed out without logout(): logout() cycles the remember-me token and saves the user, and on a deleted user that save inserts the row again.
        // The deletion has already cycled the token and ended the sessions.
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson() ? response()->json($deferred ? ['deleted' => false, 'deleting' => true] : ['deleted' => true]) : redirect('/');
    }
}
