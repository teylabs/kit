<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Http\Request;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Core\EnvironmentIndicator;
use Tey\Kit\Features\Core\ErrorPage;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Workspaces\MemberWorkspaces;
use Tey\Kit\Features\Workspaces\Workspaces;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * The document title of every page, from one source: the page's breadcrumb label (gretel), in the form `{Page} · {Product}`. At depth two
 * or more it names the nearest two crumbs, most specific first (`General · Settings · {Product}`), and it adds the workspace's name only
 * for a user with several workspaces (`Cases · {Workspace} · {Product}`). A page outside the trails (sign-in, an error) names itself
 * through `name()`, once. A page's `layout.documentTitle`, server-rendered in the first response. Outside production the environment indicator prefixes it (`[Staging] …`).
 */
final class PageTitle
{
    /** Names a page that has no breadcrumb trail (a guest page, an error): its title for this request. */
    public static function name(string $label, ?Request $request = null): void
    {
        ($request ?? request())->attributes->set('kit.page_title', $label);
    }

    public function forRequest(Request $request): string
    {
        $named = $request->attributes->get('kit.page_title');
        $labels = $this->labels($request);
        // A page that names itself (sign-in, an error) is `{Label} · {Product}` alone; the trails add the workspace.
        $workspace = is_string($named) && $named !== '' ? null : $this->workspaceName($request);

        return EnvironmentIndicator::title(implode(' · ', array_filter([...$labels, $workspace, (string) config('app.name')], fn (?string $part): bool => $part !== null && trim($part) !== '')));
    }

    /** @return list<string> the nearest two page labels, most specific first */
    private function labels(Request $request): array
    {
        $named = $request->attributes->get('kit.page_title');
        if (is_string($named) && $named !== '') {
            return [$named];
        }
        $crumbs = $request->route() !== null && $request->route()->getName() !== null && ! ErrorPage::is($request) ? $request->route()->breadcrumbs()->jsonSerialize() : [];
        $crumbs = array_values($crumbs);
        // A root crumb at home (`/`, `/@slug`) is the home icon, named by the workspace or the product: not a page label. A root crumb elsewhere is a page
        // (Account at /me on a host without workspaces) and names itself.
        if ($crumbs !== [] && SessionUiPageLayouts::isHome((string) $crumbs[0]['url'])) {
            array_shift($crumbs);
        }
        $pages = array_map(fn (array $crumb): string => (string) $crumb['title'], $crumbs);
        if ($pages === [] && $request->route()?->getName() === 'login') {
            return ['Sign in'];
        }

        return array_slice(array_reverse($pages), 0, 2);
    }

    private function workspaceName(Request $request): ?string
    {
        $user = $request->user('web');
        // Without workspaces (a core and shell host) no page belongs to one.
        if ($user === null || ! app(Registry::class)->adopts('workspaces') || count(WorkspaceUrl::memberships($user)) < 2) {
            return null;
        }
        $id = WorkspaceUrl::currentMemberId($request);

        return $id === null ? null : MemberWorkspaces::workspace($id, $user)?->name;
    }
}
