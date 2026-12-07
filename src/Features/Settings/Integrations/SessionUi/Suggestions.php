<?php

namespace Tey\Kit\Features\Settings\Integrations\SessionUi;

use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Settings\Setup\SettingFix;

/**
 * Settings that would make work go better where it applies: the named setup rows with a suggestion-level fix that are not ok now and that this person has
 * not dismissed in this workspace, by key. Never an alert and never the dashboard's banner.
 */
final class Suggestions
{
    /**
     * @param  list<string>  $keys
     * @return array<string, SettingFix>
     */
    public static function for(array $keys, Principal $principal): array
    {
        return SettingFixes::at('suggestion', $keys, $principal);
    }
}
