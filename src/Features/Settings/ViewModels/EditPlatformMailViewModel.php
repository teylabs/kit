<?php

namespace Tey\Kit\Features\Settings\ViewModels;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\Data\Action;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;
use Tey\Kit\Features\Settings\Data\MailStopView;
use Tey\Kit\Features\Settings\Data\PlatformMailView;

/**
 * Props for pages/Workspace/Settings/PlatformMail/Page.vue.
 *
 * @purpose Platform operators: set the mailing address and credit line at the foot of the platform's mail, and send a person's stopped emails again when they ask; rarely.
 */
#[TypeScript]
final class EditPlatformMailViewModel extends PageViewModel
{
    /** @param  list<MailStopView>  $stops */
    public function __construct(private string $title, private PlatformMailView $mail, private Action $save, private string $lookup = '', private array $stops = [], private string $lookupUrl = '') {}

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

    /** The address an operator looked up, to see what it stopped; empty before a lookup. */
    public function lookup(): string
    {
        return $this->lookup;
    }

    /** Where the lookup form goes (a GET with `address`). */
    public function lookupUrl(): string
    {
        return $this->lookupUrl;
    }

    /** @return list<MailStopView> the stops the looked-up address holds, newest first; empty without a lookup */
    public function stops(): array
    {
        return $this->stops;
    }

    protected function section(): ?string
    {
        return 'workspace';
    }
}
