<?php

namespace Tey\Kit\Features\SessionUi\ViewModels;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;
use Tey\Kit\Features\Core\ViewModels\PageViewModel;
use Tey\Kit\Features\SessionUi\SettingsSections;

/**
 * Props for pages/Workspace/Sections/Index/Page.vue: a settings landing page's sections, grouped.
 *
 * @purpose Members: pick the settings section they need.
 */
#[TypeScript]
final class SectionsViewModel extends PageViewModel
{
    /**
     * @param  list<array{label: string, sections: list<array{key: string, label: string, description: string, icon: string, keywords: list<string>, badge: ?string, url: string}>}>  $groups
     * @param  list<string>  $shortcuts  the keys of the sections the settings home offers first; empty on a card landing
     */
    public function __construct(private string $title, private array $groups, private bool $home = false, private array $shortcuts = []) {}

    public function title(): string
    {
        return $this->title;
    }

    /** @return list<array{label: string, sections: list<array{key: string, label: string, description: string, icon: string, keywords: list<string>, badge: ?string, url: string}>}> */
    public function groups(): array
    {
        return $this->groups;
    }

    /** Whether this is the settings home (the sidebar, a search, recent pages and shortcuts) rather than a grid of cards. */
    public function home(): bool
    {
        return $this->home;
    }

    /** @return list<string> */
    public function shortcuts(): array
    {
        return $this->shortcuts;
    }

    /** The settings home sits in the workspace's settings sidebar; a card landing has none. */
    protected function section(): ?string
    {
        return $this->home ? 'workspace' : null;
    }

    /**
     * The workspace settings home for its visible sections: the Inertia page in the settings sidebar, or their JSON for an API request, as page() answers.
     * Shortcuts the viewer may not open are left out.
     *
     * @param  list<array{key: string, label: string, description: string, group: string, icon: string, url: string}>  $sections
     * @param  list<string>  $shortcuts
     */
    public static function settingsHome(Request $request, string $title, array $sections, array $shortcuts): mixed
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return self::page($request, $title, $sections);
        }
        $keys = array_column($sections, 'key');

        return Inertia::render('Workspace/Sections/Index/Page', new self($title, SettingsSections::grouped($sections), true, array_values(array_filter($shortcuts, fn (string $key): bool => in_array($key, $keys, true)))));
    }

    /**
     * The landing page for a list of visible sections: the Inertia page, or their JSON for an API request.
     *
     * @param  list<array{key: string, label: string, description: string, group: string, icon: string, url: string}>  $sections
     */
    public static function page(Request $request, string $title, array $sections): mixed
    {
        // An app's own list too: every section draws its own icon.
        $sections = SettingsSections::distinctIcons($sections);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['sections' => array_map(fn (array $section): array => ['key' => $section['key'], 'label' => $section['label'], 'description' => $section['description'], 'group' => $section['group'], 'icon' => $section['icon'], 'url' => $section['url']], $sections)]);
        }

        return Inertia::render('Workspace/Sections/Index/Page', new self($title, SettingsSections::grouped($sections)));
    }
}
