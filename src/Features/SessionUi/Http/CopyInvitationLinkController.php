<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\Request;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\Operations\ManagePeople;

/** Copy link: a fresh link to an open invitation, shown once on People for the inviter to copy. Nothing is emailed and the previous link stops working. */
#[AuthorizedBy(ManagePeople::class)]
class CopyInvitationLinkController
{
    public function __invoke(Request $request, int $workspace, string $invitation): mixed
    {
        $user = $request->user();
        abort_unless(Users::is($user), 401);
        $issued = ManagePeople::make()->copyLink($user, $invitation);
        $link = url('/invitations/'.$issued->token);

        return $request->expectsJson() ? response()->json(['id' => (string) $issued->invitation->public_id, 'link' => $link]) : back()->with('invite_link', $link);
    }
}
