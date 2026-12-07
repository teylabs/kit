<?php

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ViewModels\ViewModel;
use Tey\Kit\Fixtures\TypeScriptLiterals\RunView as Step;

/** In PHP's global namespace: a short imported name still means the import, not a global class of the same name. */
#[TypeScript]
final class GlobalRunViewModel extends ViewModel
{
    /** @return array{next: Step|null} */
    public function upcoming(): array
    {
        return ['next' => null];
    }
}
