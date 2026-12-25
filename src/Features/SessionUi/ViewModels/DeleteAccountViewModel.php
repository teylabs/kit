<?php

namespace Tey\Kit\Features\SessionUi\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;

/**
 * Props for pages/Workspace/Account/Delete/Page.vue: delete your account with your password. Refused while you own a workspace with other members (`owned`
 * names them, and `deletes_workspaces` says whether the page may offer deleting them). The workspaces you are the only member of (`deletes`) refuse it too
 * by default (`kit.lifecycle.sole_owner`), or go with it: `unavailable`, when set, is the refusal in plain words, shown in place of the form, with
 * `unavailable_actions` as links under it (the kit's Make owner in People for each such workspace, then the app's own, DeleteAccount::unavailableActionsUsing()).
 *
 * @purpose Signed-in person: delete their own account, rarely.
 */
#[TypeScript]
final class DeleteAccountViewModel extends PageViewModel
{
    /**
     * @param  list<string>  $owned
     * @param  list<string>  $deletes
     * @param  list<\Tey\Kit\Features\Core\Data\Action>  $unavailable_actions
     */
    public function __construct(private string $title, private array $owned, private array $deletes, private bool $deletes_workspaces, private ?string $unavailable, private Action $submit, private bool $confirms_password = true, private array $unavailable_actions = []) {}

    public function title(): string
    {
        return $this->title;
    }

    /** @return list<string> the workspaces you own with other members in them: transfer ownership first */
    public function owned(): array
    {
        return $this->owned;
    }

    /** @return list<string> the workspaces you own and are the only member of: deleted with your account */
    public function deletes(): array
    {
        return $this->deletes;
    }

    /** Whether workspace deletion is on (`kit.lifecycle.workspace_delete`), so the page may offer deleting a workspace you own instead of transferring it. */
    public function deletes_workspaces(): bool
    {
        return $this->deletes_workspaces;
    }

    /** Why this account can't be deleted yet (a workspace only you belong to), shown in place of the form; null when it can. */
    public function unavailable(): ?string
    {
        return $this->unavailable;
    }

    /** @return list<\Tey\Kit\Features\Core\Data\Action> with `unavailable`: what to do about it, as links (label and URL) under the message; empty without one */
    public function unavailable_actions(): array
    {
        return $this->unavailable_actions;
    }

    public function submit(): Action
    {
        return $this->submit;
    }

    /** Whether the form asks for the current password (`kit.lifecycle.confirm_password`). */
    public function confirms_password(): bool
    {
        return $this->confirms_password;
    }

    protected function section(): ?string
    {
        return 'personal';
    }
}
