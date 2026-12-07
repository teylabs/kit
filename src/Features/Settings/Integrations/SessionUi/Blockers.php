<?php

namespace Tey\Kit\Features\Settings\Integrations\SessionUi;

use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Settings\Setup\SettingFix;

/** Settings that stop work where it applies: the named setup rows with a blocker-level fix (Registry::fix) that are not ok now, by key. Run in the workspace. */
final class Blockers
{
    /**
     * @param  list<string>  $keys
     * @return array<string, SettingFix>
     */
    public static function for(array $keys, Principal $principal): array
    {
        return SettingFixes::at('blocker', $keys, $principal);
    }
}
