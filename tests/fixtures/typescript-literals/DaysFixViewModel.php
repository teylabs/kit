<?php

namespace Tey\Kit\Fixtures\TypeScriptLiterals;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Settings\ViewModels\SettingFixViewModel;

#[TypeScript]
final class DaysFixViewModel extends SettingFixViewModel
{
    /** @return list<'mon'|'tue'> */
    public function days(): array
    {
        return [];
    }
}
