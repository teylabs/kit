# SettingsSection

One block of a settings page: `title`, `description`, the body in the default slot, and footer `actions` (descriptors, emitted as `action`) or a `#footer` slot. It draws its own card on any ground, so a List, EmptyState or DescriptionList inside draws no second one. `level` is the heading level (2 by default). Its rules and title follow the card variant tokens ([cards.md](cards.md), Variants), so a theme's `open` look reaches it too; `variant` (`ruled` or `open`) picks one for this section.

```vue
<SettingsSection title="Accounts" description="Where each kind of sale is booked." :actions="[save]">
    <List label="Accounts"><ListRow title="Room hire" description="4010 · Rental income" /></List>
</SettingsSection>
```

Tailwind and the theme tokens only. Browser specimen: `?section-shapes` (`&dark`), with `KIT_SECTION_SHAPES_SCREENSHOT=<path prefix>` saving each scheme at 1440 and 390px.

## Placing a section

An app groups and orders its settings sidebar itself, including the kit's own sections. `Registry::placeSettingsSection($scope, $key, label:, description:, group:, order:, icon:, keywords:)` gives a registered section a new label, description, group, order or icon (null keeps what was registered), and more search words (below); its key, address and ability stay. The landing page, the sidebar and the kit page's title and breadcrumb all read the placed label, so they agree. Call it from an app provider, before or after the kit registers the section:

```php
$registry->placeSettingsSection('workspace', 'general', 'Hub details', group: 'Hub', order: 100, icon: 'building-2');
```

A section placed twice refuses; a placement nothing registers is ignored, with a warning from `checkIcons()` in local and testing.

## Settings home

On a phone (below `sm`) the settings sidebar, in workspace settings and on the Account pages alike, is one select over the page, with the groups as option groups, so the page's title and content come first (the nested-navigation rule, [shell.md](shell.md)). `<SettingsFrame :select="false">` keeps the list at the top instead.

At every width the sidebar is headed by the settings area's name ("Settings", "Account"), the word on the menu item that opened it, and the page's h1 names the section. By default the name is the trail's first crumb below home, so `kit.settings.title` and `placeSettingsSection` reach it too; the landing, whose own h1 is that name, draws none. `<SettingsFrame title="Business settings">` names it for an app's own settings layout, and `:title="false"` draws none. A module sidebar that `<Page>` frames draws none.

`kit.settings.home` (off by default) makes the workspace settings landing a home in the settings sidebar instead of a grid of cards:

- the sidebar is led by a home item (`house`, named `kit.settings.title`), current only on the landing;
- a search box finds sections by every word of the term in their label, description, group or search words (below). A word matches anywhere in them, so a prefix matches; a misspelt word does not. The header palette's `kit.settings` provider (registered while the home is on) uses the same rule on the same list, so both find the same sections;
- a search with no match shows a compact EmptyState;
- "Recently opened" lists the sections last opened on this device (SettingsFrame records them; the home shows only sections it lists, so nothing the viewer may no longer open), with a "Nothing opened yet" EmptyState until there are some;
- "Shortcuts" are `kit.settings.shortcuts`, section keys in the order offered, left out when the viewer may not open them.
- on a phone the sidebar folds behind an "All sections" button (`SettingsFrame`'s `collapse`) in place of the select, so the search and shortcuts come first.

A module with its own layout (Billing, Reports) joins the sidebar as a link section, `settingsSection(…, link: 'billing')`: it opens its own page, with no settings route. A personal section's `link` is a path under `/me` (`link: 'notifications/preferences'` opens `/me/notifications/preferences`).

```php
// config/kit.php
'settings' => ['home' => true, 'title' => 'Admin', 'shortcuts' => ['billing', 'people', 'general']],
```

## Search words

A section's `keywords` are extra words search finds it by, beyond its label, description and group, and are never shown: `settingsSection(…, keywords: ['mcp', 'oauth'])`. They are lower-cased and de-duplicated, and every word of a search must still match (`mcp billing` finds nothing when no section has both). The kit's own sections carry a few each: Agent Integration answers `mcp`, `api`, `token`, `oauth`, `claude` and `chatgpt`; People answers `members`, `invite`, `team` and `roles`. An app adds its own words to any section, the kit's included, with `placeSettingsSection(…, keywords: [...])`; they are added to the registered words, not put in their place:

```php
$registry->placeSettingsSection('workspace', 'people', keywords: ['staff', 'crew']);
```

## Section icons

A settings section's `icon` (`Registry::settingsSection(…, icon: 'receipt')`) is a lucide name in kebab case, drawn on the settings landing's card and in the sidebar by `SectionIcon`. The kit keeps an explicit allow-list, one import per name, so the bundle stays bounded; `Registry::ICONS` is the same list: `badge-check`, `bell`, `book-user`, `building`, `building-2`, `calendar`, `calendar-check`, `calendar-clock`, `calendar-days`, `chart-column`, `chart-pie`, `clipboard-list`, `clock`, `coffee`, `contact`, `credit-card`, `door-open`, `file-signature`, `files`, `frame`, `gauge`, `hand-heart`, `house`, `inbox`, `key-round`, `landmark`, `layout-grid`, `mail`, `mailbox`, `map-pin`, `message-circle-question`, `newspaper`, `package-plus`, `palette`, `percent`, `plug`, `receipt`, `repeat`, `router`, `settings`, `shield-check`, `shopping-cart`, `sliders-horizontal`, `sparkles`, `tablet-smartphone`, `tags`, `ticket`, `timer`, `trending-up`, `user`, `user-check`, `user-plus`, `users` and `trash-2`. A module page's name outside the list stops the boot in local and testing (`Registry::checkIcons()`); a settings section's logs a warning there.

Every section a landing, the sidebar or search lists draws its own icon (`SettingsSections::distinctIcons()`, applied to the visible sections and to the list an app hands `SectionsViewModel::page()`). A section keeps its icon unless an earlier one in the list already draws it; one with no icon, an unknown one or a taken one gets the first free icon its label or search words suggest ("billing" a receipt, "integration" a plug, "brand" a palette, "delete" a bin), else the first free one in the list above. The gear is never handed out, so five sections registered without icons draw five different ones. Give each section the icon that fits it; the suggestion is a fallback. The kit's own sections each have their own: General `sliders-horizontal`, Email sending `mail`, Platform mail `mailbox`, People `users`, Agent Integration `plug`, Setup `gauge`, Delete workspace and Delete account `trash-2`. A module page (`modulePage(…, icon:)`, shell.md) draws its icon in its sidebar item, tab or pill, and none when it has none.

A section landing with exactly one group whose label equals the page title (Admin's landing, grouped as Admin) draws no group heading, so the title doesn't read twice. A landing with several groups keeps every heading. Adding a name is a kit change to `SectionIcon.vue`.
