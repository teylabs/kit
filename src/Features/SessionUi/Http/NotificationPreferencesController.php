<?php

namespace Tey\Kit\Features\SessionUi\Http;

use Illuminate\Http\Request;
use Inertia\Inertia;
use InertiaUI\Notifications\NotificationPreferences;
use Tey\Kit\Features\SessionUi\ViewModels\NotificationPreferencesViewModel;

/**
 * /me/notifications/preferences (`kit.notification_centre.preferences`): the page around inertiaui/notifications' own preferences component, which reads and saves through
 * the package's endpoints. The page says when digests go out, from the package's `digests` config, while a category offers one.
 */
class NotificationPreferencesController
{
    public function show(Request $request): mixed
    {
        abort_unless($request->user('web') !== null, 401);

        return Inertia::render('Workspace/Account/Notifications/Page', new NotificationPreferencesViewModel('Notification preferences', self::digests()));
    }

    /** "hourly at the start of each hour, daily at 08:00 or weekly on Mondays at 08:00", the frequencies the package offers, or null when no category has a digest. */
    public static function digests(): ?string
    {
        if (! collect(NotificationPreferences::categories())->contains(fn (array $category): bool => $category['digest'])) {
            return null;
        }
        $time = (string) config('inertia-notifications.digests.time', '08:00');
        $weekday = ucfirst(strtolower((string) config('inertia-notifications.digests.weekday', 'monday')));
        $phrases = ['hourly' => 'hourly at the start of each hour', 'daily' => 'daily at '.$time, 'weekly' => 'weekly on '.$weekday.'s at '.$time];
        $offered = array_values(array_intersect_key($phrases, array_flip(NotificationPreferences::offeredFrequencies())));

        return $offered === [] ? null : collect($offered)->join(', ', ' or ');
    }
}
