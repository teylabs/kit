<?php

namespace Tey\Kit\Features\Core;

use Tey\Concierge\Concierge;
use Tey\Concierge\Contracts\Member;
use Tey\Concierge\Contracts\Workspace;
use Tey\Concierge\Models\Membership;

/**
 * Concierge, with its membership read answered through RequestMemo, so the reads Concierge makes for a page (the members index, the grant policy)
 * reuse the one the kit's middleware made. Outside a request, and after any write, lock or rollback, it reads afresh, as Concierge's own does. The kit
 * puts it in place of Concierge's own class only; a host that binds its own Concierge keeps it. Final, so no override of `membership()` is bypassed.
 */
final class KitConcierge extends Concierge
{
    public function membership(Member $user, Workspace $workspace): ?Membership
    {
        return RequestMemo::membership($user, $workspace);
    }

    /** @internal Concierge's own read, which RequestMemo::membership() remembers. */
    public function readMembership(Member $user, Workspace $workspace): ?Membership
    {
        return parent::membership($user, $workspace);
    }
}
