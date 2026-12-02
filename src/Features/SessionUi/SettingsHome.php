<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Http\Request;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * The workspace settings landing as a home (`kit.settings.home`, docs/settings-section.md › Settings home): it draws the settings sidebar, led by itself,
 * with a search over the sections, the ones recently opened on this device and the app's `shortcuts`; the header palette finds the same sections
 * (SettingsSearch). Off, the landing is the card grid it always was. `title` names the landing, its crumb and its sidebar item.
 */
final class SettingsHome
{
    public static function enabled(): bool
    {
        return (bool) config('kit.settings.home', false);
    }

    public static function title(): string
    {
        return (string) config('kit.settings.title', 'Settings');
    }

    /** The landing's URL in the request's form (short or `@`), for the current workspace. */
    public static function url(Request $request): string
    {
        return WorkspaceUrl::to((int) WorkspaceUrl::currentMemberId($request), 'settings', null, $request);
    }

    /** @return list<string> the section keys the home offers as shortcuts, in the app's order; a key the viewer may not open is left out where it is shown */
    public static function shortcuts(): array
    {
        return array_values(array_filter((array) config('kit.settings.shortcuts', []), 'is_string'));
    }
}
