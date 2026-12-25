<?php

namespace Tey\Kit\Features\SessionUi;

use Illuminate\Http\Request;
use RuntimeException;
use Tey\Concierge\Contracts\Workspace;
use Tey\Kit\Features\Access\Access;
use Tey\Kit\Features\Core\Principal;
use Illuminate\Support\Facades\Gate;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\Core\RequestMemo;
use Tey\Kit\Features\Workspaces\WorkspaceUrl;

/** What the settings landing pages list: the registered sections a user may open, grouped, in the registry's order. */
final class SettingsSections
{
    /**
     * @param  ?Workspace  $workspace  the workspace whose context the caller has entered, or null for the personal scope
     * @return list<array{key: string, label: string, description: string, group: string, icon: string, keywords: list<string>, url: string}>
     */
    public static function visible(string $scope, ?Workspace $workspace, Principal $principal, Request $request): array
    {
        $visible = [];
        foreach (app(Registry::class)->settingsSections($scope) as $section) {
            // The danger zone's deletions are listed only when the host has turned them on (Deletions).
            if ($section['key'] === 'delete' && ! Deletions::enabled($scope === 'personal' ? Deletions::ACCOUNT : Deletions::WORKSPACE)) {
                continue;
            }
            if ($section['ability'] !== null && ! self::may($section['ability'], $principal)) {
                continue;
            }
            $visible[] = ['key' => $section['key'], 'label' => $section['label'], 'description' => $section['description'], 'group' => $section['group'], 'icon' => $section['icon'], 'keywords' => $section['keywords'] ?? [], 'badge' => ($section['placeholder'] ?? false) ? 'Planned' : null, 'url' => $scope === 'personal' || $workspace === null ? '/me/'.($section['link'] ?? $section['key']) : WorkspaceUrl::to($workspace, $section['link'] ?? 'settings/'.$section['key'], null, $request)];
        }

        return self::distinctIcons($visible);
    }

    /** Words in a section's label or search words that suggest an icon, for a section that has none of its own or one an earlier section already draws. */
    private const SUGGESTED = [
        'plug' => ['integration', 'integrations', 'api', 'connect', 'connections', 'webhook', 'webhooks', 'agent', 'agents', 'mcp'],
        'receipt' => ['billing', 'invoice', 'invoices', 'tax', 'taxes', 'fees'],
        'credit-card' => ['payment', 'payments', 'card', 'plan', 'plans', 'subscription', 'subscriptions'],
        'palette' => ['brand', 'branding', 'appearance', 'theme', 'colours', 'colors', 'logo'],
        'bell' => ['notification', 'notifications', 'alerts', 'reminders'],
        'users' => ['people', 'members', 'team', 'staff', 'users'],
        'calendar-clock' => ['hours', 'schedule', 'scheduling', 'calendar', 'availability', 'booking', 'bookings'],
        'map-pin' => ['location', 'locations', 'address', 'addresses', 'region', 'regions'],
        'globe' => ['domain', 'domains', 'website', 'site', 'language', 'languages', 'locale'],
        'mailbox' => ['mail', 'email', 'emails', 'inbox'],
        'shield-check' => ['security', 'privacy', 'permissions', 'roles', 'access', 'compliance'],
        'tags' => ['tags', 'categories', 'labels', 'types'],
        'files' => ['documents', 'files', 'templates', 'reports'],
        'store' => ['store', 'shop', 'products', 'catalogue', 'catalog'],
        'chart-column' => ['analytics', 'metrics', 'statistics', 'usage'],
        'sparkles' => ['ai', 'models', 'assistant', 'automation'],
        'target' => ['scoring', 'score', 'scores', 'goals', 'targets'],
        'user-check' => ['reviewers', 'reviews', 'approvals', 'approvers', 'assignments'],
        'trash-2' => ['delete', 'remove'],
    ];

    /**
     * Gives every section in a list its own icon, so no two cards on a landing (or rows in the sidebar) look alike: each keeps its own icon unless an earlier
     * section already draws it, and one with none, an unknown one or a taken one gets the first free icon its label or search words suggest (SUGGESTED), else
     * the first free one in Registry::ICONS. The gear (`settings`) is never handed out, only kept when a section asks for it first.
     *
     * @template T of array{label: string, icon: ?string, keywords?: list<string>}
     *
     * @param  list<T>  $sections
     * @return list<T>
     */
    public static function distinctIcons(array $sections): array
    {
        $taken = [];
        $pending = [];
        foreach ($sections as $index => $section) {
            $icon = $section['icon'] ?? null;
            if (is_string($icon) && in_array($icon, Registry::ICONS, true) && ! isset($taken[$icon])) {
                $taken[$icon] = true;
            } else {
                $pending[] = $index;
            }
        }
        foreach ($pending as $index) {
            $words = preg_split('/[^a-z0-9]+/', mb_strtolower($sections[$index]['label'].' '.implode(' ', $sections[$index]['keywords'] ?? [])), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $suggested = array_keys(array_filter(self::SUGGESTED, fn (array $hints): bool => array_intersect($hints, $words) !== []));
            $free = array_values(array_filter([...$suggested, ...Registry::ICONS], fn (string $icon): bool => $icon !== 'settings' && ! isset($taken[$icon])));
            $sections[$index]['icon'] = $free[0] ?? 'settings';
            $taken[$sections[$index]['icon']] = true;
        }

        return $sections;
    }

    /**
     * @param  list<array{key: string, label: string, description: string, group: string, icon: string, keywords?: list<string>, url: string}>  $sections
     * @return list<array{label: string, sections: list<array{key: string, label: string, description: string, icon: string, keywords: list<string>, url: string}>}> groups in the order they first appear
     */
    public static function grouped(array $sections): array
    {
        $groups = [];
        foreach ($sections as $section) {
            $groups[$section['group']][] = ['key' => $section['key'], 'label' => $section['label'], 'description' => $section['description'], 'icon' => $section['icon'], 'keywords' => $section['keywords'] ?? [], 'badge' => $section['badge'] ?? null, 'url' => $section['url']] + (isset($section['current']) ? ['current' => $section['current']] : []);
        }

        return array_map(fn (string $label, array $items): array => ['label' => $label, 'sections' => $items], array_keys($groups), array_values($groups));
    }

    /**
     * Whether a section answers a search: every word of the term appears in its label, description, group or search words (Registry::settingsSection()'s `keywords`), ignoring case. The settings home's box
     * (Workspace/Sections/Index/Page.vue) applies the same rule to the same list, so it and the header palette (SettingsSearch) find the same sections.
     *
     * @param  array{label: string, description: string, group: string, keywords?: list<string>}  $section
     */
    public static function matches(array $section, string $term): bool
    {
        $haystack = mb_strtolower($section['label'].' '.$section['description'].' '.$section['group'].' '.implode(' ', $section['keywords'] ?? []));
        $words = preg_split('/\s+/', mb_strtolower(trim($term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $words !== [] && array_filter($words, fn (string $word): bool => ! str_contains($haystack, $word)) === [];
    }

    private static function may(string $ability, Principal $principal): bool
    {
        // An ability that is no workspace capability (Platform mail's `concierge.manage-tenants`, for operators) is the Gate's to answer, as the route's is.
        if (app(Registry::class)->capabilityFor($ability) === null) {
            $user = RequestMemo::user($principal->actorId);

            return $user !== null && Gate::forUser($user)->allows($ability);
        }
        try {
            app(Access::class)->authorize($principal, $ability);

            return true;
        } catch (RuntimeException) {
            return false;
        }
    }
}
