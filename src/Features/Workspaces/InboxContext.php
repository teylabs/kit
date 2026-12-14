<?php

namespace Tey\Kit\Features\Workspaces;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InertiaUI\Notifications\Inbox;

/**
 * The shell's notification centre (`kit.notification_centre.enabled`, docs/notification-centre.md) in a workspace app: the current workspace is the inbox's
 * context, so a person sees their own notifications (the package always reads the signed-in notifiable's) sent `for()` the workspace they are in, and those
 * sent for no workspace. Set at boot only while the centre is on; a host's own `Inbox::resolveContextUsing()` in its AppServiceProvider boots later and wins.
 */
final class InboxContext
{
    /**
     * The current workspace, and only one the signed-in person is an active member of (WorkspaceUrl::currentMemberId), so a slug or a stale session never
     * opens another workspace's notifications. Null outside a workspace: the person's notifications sent for no workspace.
     */
    public static function for(Request $request): ?Model
    {
        $id = WorkspaceUrl::currentMemberId($request);

        return $id === null ? null : Workspaces::find($id);
    }

    public static function register(): void
    {
        if (config('kit.notification_centre.enabled', false) && class_exists(Inbox::class)) {
            Inbox::resolveContextUsing(fn (Request $request): ?Model => self::for($request));
        }
    }
}
