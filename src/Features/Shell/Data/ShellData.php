<?php

namespace Tey\Kit\Features\Shell\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The shell's server-built view: the product, a workspace switcher, the nav in its slots, the active module's SubNav, the user and the environment. */
#[TypeScript]
final class ShellData extends Data
{
    /**
     * @param  array{label: string, url: string, current: bool}  $account  the account entry of the workspace menu; `current` on an account page
     * @param  array{name: string, url: string, logomark: ?string, logomark_dark: ?string, logomark_bar: ?string, wordmark: ?string, wordmark_dark: ?string, lockup: bool, lockup_image: ?string}  $product  the platform's identity: `APP_NAME`, its home and its logomark; never a workspace's name
     * @param  ?array{id: int, name: string, url: ?string, settings: ?\Tey\Kit\Features\Core\Data\Action, all: ?\Tey\Kit\Features\Core\Data\Action, leave: ?\Tey\Kit\Features\Core\Data\Action, create: ?\Tey\Kit\Features\Core\Data\Action}  $workspace  the workspace the bar names: the current one, or the only one; `settings` is present only when the viewer can open a settings section; `all` (the chooser) only with two or more workspaces; `leave` only for a member who is not the owner; `create` (New workspace) only while WorkspaceChooser::createAction() offers one
     * @param  ?array{current: ?array{id: int, name: string}, choices: list<array{id: int, name: string, slug: string, current: bool}>, landings: string}  $switcher  the viewer's workspaces, by name; the shell renders what is here and decides nothing. The page each opens on is not sent: the switcher asks for it with a partial reload of the optional `kitSwitcherLandings` prop (a list of `{id, url}`, `url` null where the viewer may open nothing) when it opens, or on hover or focus; `landings` is the JSON address a switcher scaffolded before 0.147 loads instead
     * @param  list<array{label: string, url: string, current: bool, group: string}>  $navigation  the current workspace's primary pages, with Settings as one link after them
     * @param  ?array{name: string, email: string, initials: string, avatar_url: ?string, avatar_url_2x: ?string, avatar_color: string, items: list<array{label: string, url: string, current: bool, group: string}>}  $user  the signed-in user and their menu pages; null for a guest
     * @param  array{home: string, switcher: string, sign_in: string, sign_out: ?string}  $links
     * @param  array{identity: string, credit: string, links: list<array{label: string, url: string}>}  $footer  the web footer's lines: the identity, the credit line, then Terms and Privacy; no © by default (an optional © line is the app's, never flagged)
     * @param  ?array{label: string, items: list<array{label: string, url: string, current: bool, group?: string}>, child?: array{label: string, items: list<array{label: string, url: string, current: bool}>}}  $subNavigation  read by the Layout's `subNav="strip"` option, which draws it as the SubNav strip under the header; by default the module's pages reach the page as its `layout.navigation` (PageLayout), drawn by <Page> as tabs. The active module's pages the viewer may open, in order, named by the module, with `child`, a nested module's row, while one of its pages is current; null without one
     * @param  ?array{url: string, label: string, placeholder: string}  $search  global search in the workspace being viewed: present only while the viewer may search it (workspace.search on); the header shows its box
     */
    public function __construct(public array $account, public array $product, public ?array $workspace, public ?array $switcher, public array $navigation, public ?array $user, public array $links, public array $footer, public ShellKind $kind = ShellKind::App, public ?array $subNavigation = null, public ?array $search = null) {}
}
