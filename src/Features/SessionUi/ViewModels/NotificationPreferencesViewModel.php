<?php

namespace Tey\Kit\Features\SessionUi\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;

/**
 * Props for pages/Workspace/Account/Notifications/Page.vue: which notifications reach the person, on which channel, how often, and on which devices. The
 * preferences and the devices themselves load from inertiaui/notifications' own endpoints, through its component; the page only carries when digests go out.
 *
 * @purpose Signed-in person: choose which notifications reach them, where and how often, and turn push on for this device.
 */
#[TypeScript]
final class NotificationPreferencesViewModel extends PageViewModel
{
    /** @param  ?string  $digests  when digests go out ("hourly at the start of each hour, daily at 08:00 …"), or null when no category offers one */
    public function __construct(private string $title, private ?string $digests) {}

    public function title(): string
    {
        return $this->title;
    }

    public function digests(): ?string
    {
        return $this->digests;
    }

    protected function section(): ?string
    {
        return 'personal';
    }
}
