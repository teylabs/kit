<?php

namespace Tey\Kit\Features\Settings\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;
use Tey\Kit\Features\Settings\Data\PlatformMailView;

/**
 * Props for pages/Workspace/Settings/PlatformMail/Page.vue.
 *
 * @purpose Platform operators: set the mailing address and credit line at the foot of the platform's mail; rarely.
 */
#[TypeScript]
final class EditPlatformMailViewModel extends PageViewModel
{
    public function __construct(private string $title, private PlatformMailView $mail, private Action $save) {}

    public function title(): string
    {
        return $this->title;
    }

    public function mail(): PlatformMailView
    {
        return $this->mail;
    }

    /** Save: only operators reach the page, and each may save. */
    public function save(): Action
    {
        return $this->save;
    }

    protected function section(): ?string
    {
        return 'workspace';
    }
}
