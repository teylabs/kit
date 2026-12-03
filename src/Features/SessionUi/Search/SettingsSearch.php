<?php

namespace Tey\Kit\Features\SessionUi\Search;

use Tey\Kit\Features\SessionUi\SettingsSections;
use Tey\Kit\Features\Workspaces\Workspaces;

/**
 * The workspace's settings sections the viewer may open, found by their label, description, group or search words (SettingsSections::matches(), the settings home's own
 * rule), so the palette and the home's search box find the same sections. Registered while the settings home is on (`kit.settings.home`).
 */
final class SettingsSearch implements SearchProvider
{
    public function search(SearchQuery $query): array
    {
        $workspace = Workspaces::find($query->workspace);
        if ($workspace === null || $query->request === null) {
            return [];
        }
        $found = array_filter(SettingsSections::visible('workspace', $workspace, $query->principal, $query->request), fn (array $section): bool => SettingsSections::matches($section, $query->term));

        return array_map(fn (array $section): SearchResult => new SearchResult(id: $section['key'], label: $section['label'], url: $section['url'], description: $section['description'], meta: $section['group'] === '' ? null : $section['group']), array_slice(array_values($found), 0, $query->limit));
    }
}
