<?php

namespace Tey\Kit\Fixtures\TypeScriptLiterals;

use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\MergeProp;
use Inertia\OptionalProp as Later;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ViewModels\ViewModel;
use Tey\Kit\Fixtures\TypeScriptLiterals\RunView as Step;

#[TypeScript]
final class RunViewModel extends ViewModel
{
    /** @return list<array<string, mixed>> another package's rows, named by the attribute */
    #[LiteralTypeScriptType('import("@/components/feed/types").FeedNode[]')]
    public function rows(): array
    {
        return [];
    }

    /** @return Later<list<array<string, mixed>>> */
    #[LiteralTypeScriptType('ChatProps')]
    public function chat(): Later
    {
        return Inertia::optional(fn (): array => []);
    }

    /** @return 'queued'|'running' */
    public function status(): string
    {
        return 'queued';
    }

    /** @return list<array{id: int, state: 'ok'|'failed'}> */
    public function steps(): array
    {
        return [];
    }

    /** @return Later<array{temp: int, sky: 'clear'|'rain'}|null> */
    public function weather(): Later
    {
        return Inertia::optional(fn (): ?array => null);
    }

    /** @return DeferProp<list<string>> */
    public function history(): DeferProp
    {
        return Inertia::defer(fn (): array => []);
    }

    /** @return MergeProp<list<int>> */
    public function feed(): MergeProp
    {
        return Inertia::merge([]);
    }

    /** @return OptionalProp<int> an app's own class of the same name (this namespace's), not Inertia's */
    public function own(): OptionalProp
    {
        return new OptionalProp(1);
    }

    /** @return array{next: Step|null} a short imported name, which a global class of the same name (an app's facade alias) must not shadow */
    public function upcoming(): array
    {
        return ['next' => null];
    }
}
