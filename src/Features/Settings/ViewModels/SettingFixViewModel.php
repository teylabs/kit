<?php

namespace Tey\Kit\Features\Settings\ViewModels;

use Tey\Kit\Features\Core\ViewModels\ViewModel;

/**
 * A setup fix form's props (Registry::fix), as a ViewModel the form page can name: `defineProps<WorkingDaysFixViewModel>()`. Extend it with the form's own
 * props and `#[TypeScript]`, and return an instance from the fix's props closure (`fn (Workspace $w) => new WorkingDaysFixViewModel($w)`). The kit sets
 * `title` (the fix's label) and `return` (the page to go back to) before it renders, so the generated type carries both. `action` is the section's save URL;
 * override it.
 */
abstract class SettingFixViewModel extends ViewModel
{
    protected bool $standalone = true;

    private string $fixTitle = '';

    private string $fixReturn = '';

    /** The fix's label, set by the kit. */
    public function title(): string
    {
        return $this->fixTitle;
    }

    /** The section's save URL; null when the form posts nowhere of its own. */
    public function action(): ?string
    {
        return null;
    }

    /** Where Save and Cancel go back to: the page the person came from (FixReturn), set by the kit. */
    public function return(): string
    {
        return $this->fixReturn;
    }

    /** The kit's half: the fix's label and the page to return to. */
    public function forFix(string $title, string $return): static
    {
        $this->fixTitle = $title;
        $this->fixReturn = $return;

        return $this;
    }
}
