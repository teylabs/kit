<?php

namespace Tey\Kit\Features\SessionUi\Dashboard;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/**
 * The dashboard's setup banner (SetupBanner): one slim line above the widget grid, "N of M set up · next: …" with Dismiss and Continue setup, or an alert
 * when a workspace setup row starts failing after a dismiss. It counts the workspace's onboarding steps for those who manage its settings and the
 * viewer's own steps for everyone, so it is registered behind dashboard.read. The kit's dashboard page draws it above the grid, with no card around it;
 * an app's own dashboard that renders <WidgetGrid> with every frame gets it as a card. Hidden once nothing is left, or once dismissed with nothing new failing.
 */
#[TypeScript]
final class SetupWidget extends Widget
{
    /** @var array<string, mixed>|false|null */
    private array|false|null $state = false;

    public function title(): string
    {
        return 'Set up this workspace';
    }

    public function component(): string
    {
        return 'setup';
    }

    /** @return 'task'|'feed'|'status'|'setup' */
    public function kind(): string
    {
        return 'setup';
    }

    /** @return 'main'|'aside' */
    public function region(): string
    {
        return 'aside';
    }

    public function headless(): bool
    {
        return true;
    }

    public function visible(): bool
    {
        return $this->banner() !== null;
    }

    /** @return array{mode: 'progress'|'alert', done: int, total: int, next: string|null, continue_url: string, alert: array{label: string, detail: string|null, url: string, fix: \Tey\Kit\Features\Core\Data\Action|null}|null, dismiss_url: string}|null */
    public function banner(): ?array
    {
        if ($this->state === false) {
            $this->state = SetupBanner::for($this->context->principal, $this->context->workspace);
        }

        return $this->state === null ? null : [...$this->state, 'dismiss_url' => WorkspaceUrl::to($this->context->workspace, 'setup/banner', 'session-ui', $this->context->request)];
    }
}
