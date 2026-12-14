<?php

namespace Tey\Kit\Features\Settings\Integrations\SessionUi\Http;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Tey\Kit\Features\Core\Concerns\Toastable;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\Routing\AuthorizedBy;
use Tey\Kit\Features\Core\Users;
use Tey\Kit\Features\SessionUi\SafeRedirect;
use Tey\Kit\Features\SessionUi\UserState;
use Tey\Kit\Features\Settings\Integrations\SessionUi\SettingFixes;
use Tey\Kit\Features\Settings\ViewModels\SettingFixViewModel;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * A setup row's inline fix (Registry::fix): its form in a server-driven modal over the page the person came from, and Dismiss on a suggestion.
 * Authorised here, inside the workspace, by the fix's own ability.
 */
#[AuthorizedBy(SettingFixes::class)]
class SettingFixModalController
{
    use Toastable;

    public function edit(Request $request, int $workspace, string $key): mixed
    {
        $principal = $this->principal($request);
        $fix = app(Registry::class)->setupFix($key);
        abort_if($fix === null || $fix['form'] === null, 404);
        abort_unless(SettingFixes::allowed($principal, $fix['ability']), 403);
        $setup = WorkspaceUrl::to($workspace, 'settings/setup', 'settings');
        $query = $request->query('return');
        $return = SafeRedirect::sameOrigin(is_string($query) ? $query : $request->headers->get('referer'), $setup, $request->getSchemeAndHttpHost());
        $props = $fix['props'] === null ? [] : ($fix['props'])(Workspaces::required());
        // A SettingFixViewModel carries title, action and return in its own props, so its generated type is the form's whole payload.
        if ($props instanceof SettingFixViewModel) {
            return Inertia::modal($fix['form'], $props->forFix($fix['label'], $return)->toArray())->baseUrl($return);
        }

        return Inertia::modal($fix['form'], [...$props, 'title' => $fix['label'], 'action' => $props['action'] ?? null, 'return' => $return])->baseUrl($return);
    }

    /** Dismiss a suggestion for this person in this workspace. Anyone who reads the settings may; a blocker is never dismissed. */
    public function destroy(Request $request, int $workspace, string $key): mixed
    {
        $principal = $this->principal($request);
        abort_unless((app(Registry::class)->setupFix($key)['level'] ?? null) === 'suggestion', 404);
        abort_unless(SettingFixes::allowed($principal, 'settings.read'), 403);
        UserState::set($principal->actorId, SettingFixes::DISMISSED.$key, '1', $workspace);

        $this->toast('Hidden. It stays in Settings → Setup.');

        return redirect()->back(303, [], WorkspaceUrl::to($workspace, '', 'session-ui'));
    }

    private function principal(Request $request): Principal
    {
        $user = $request->user();
        abort_unless(Users::is($user), 401);

        return new Principal((int) $user->getKey());
    }
}
