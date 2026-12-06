<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Tey\Kit\Features\Core\Concerns\Toastable;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\Dashboard\SetupBanner;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/** Dismiss on the dashboard's setup banner (SetupBanner, which authorises): hidden for this person in this workspace until a setup row starts failing. */
#[AuthorizedBy(SetupBanner::class)]
class SetupBannerController
{
    use Toastable;

    public function destroy(Request $request, int $workspace): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Users::is($user), 401);
        SetupBanner::dismiss(new Principal((int) $user->getKey()), $workspace);
        $this->toast('Hidden. Setup stays in Settings → Setup and the welcome steps.');

        return redirect()->to(WorkspaceUrl::to($workspace, '', 'session-ui', $request), 303);
    }
}
