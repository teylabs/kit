<?php

// The starter feature library under src/Features: dependency graph, autoloading, registry wiring and controller redirects; no database.
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Symfony\Component\HttpFoundation\Response;
use Tey\Kit\Brand;
use Tey\Kit\Features\Core\CoreProvider;
use Tey\Kit\Features\Core\Data\ChecklistAction;
use Tey\Kit\Features\Core\Data\ChecklistItem;
use Tey\Kit\Features\Core\Principal;
use Tey\Kit\Features\Core\Registry;
use Tey\Kit\Features\FeaturesServiceProvider;
use Tey\Kit\Features\Mcp\Operations\WorkspaceConnection;
use Tey\Kit\Features\Mcp\Runs\ReadRun;
use Tey\Kit\Features\Workspaces\Slugs;

$loader = require $argv[1];
$loader->addPsr4('Tey\\Kit\\', dirname(__DIR__).'/src', true);

/** The starter's FeatureGraphTest::REQUIRES at teylabs/starter 9f8405b, plus Shell (core only), which SessionUi now requires (with Core alone, since 0.6.0), and WorkspaceUi (SessionUi's workspace pages), which Notes now requires; the allowed set is the transitive closure. */
const REQUIRES = [
    'Core' => [],
    'Workspaces' => ['Core'],
    'Access' => ['Workspaces'],
    'Settings' => ['Workspaces', 'Access'],
    'Mcp' => ['Workspaces', 'Access'],
    'Shell' => ['Core'],
    'SessionUi' => ['Core', 'Shell'],
    'WorkspaceUi' => ['Workspaces', 'Access', 'Shell', 'SessionUi'],
    'Notes' => ['Workspaces', 'Access', 'WorkspaceUi'],
    'Finalize' => ['Workspaces', 'Access'],
    'Deliver' => ['Workspaces', 'Access', 'Finalize'],
    'EarlyAccess' => ['Workspaces'],
];
/**
 * SessionUi files that may use workspaces and access (workspace-ui's closure). Since the splits session-ui needs only core and shell, but these classes keep
 * their `SessionUi` names: workspace-ui's controllers, widgets, search and operations, which run only with workspace-ui, and the few shared ones (PageShell,
 * PageTitle, Onboarding, SettingsNav, SettingsSections, PlaceholderRoutes, the first-run demo, SessionStatusController's `in`) that reach workspaces only once it is adopted.
 * composer test:session-ui-core proves at runtime that a core and shell host loads none of it.
 */
const SESSION_UI_WORKSPACE_FILES = [
    'SessionUi/Dashboard/PeopleList.php',
    'SessionUi/Dashboard/SetupBanner.php',
    'SessionUi/Dashboard/SetupWidget.php',
    'SessionUi/Dashboard/PeopleWidget.php',
    'SessionUi/Dashboard/SaveWidgetSort.php',
    'SessionUi/Dashboard/Widget.php',
    'SessionUi/Dashboard/Widgets.php',
    'SessionUi/Dashboard/YouWidget.php',
    'SessionUi/Deletions.php',
    'SessionUi/FirstRunDemoCommand.php',
    'SessionUi/Http/DashboardController.php',
    'SessionUi/Http/InvitationAccountController.php',
    'SessionUi/Http/InvitationController.php',
    'SessionUi/Http/MemberController.php', 'SessionUi/Http/SuspendMemberController.php', 'SessionUi/Http/ReinstateMemberController.php', 'SessionUi/Http/TenantInvitationAccountController.php', 'SessionUi/TenantInvites.php', 'SessionUi/Http/TenantInvitationController.php', 'SessionUi/Http/TenantInvitationResponses.php',
    'SessionUi/Http/NoWorkspaceController.php',
    'SessionUi/Http/OwnershipController.php',
    'SessionUi/Http/PeopleController.php',
    'SessionUi/Http/PeopleInvitationController.php',
    'SessionUi/Http/PeopleModalController.php',
    'SessionUi/Http/PlaceholderController.php',
    'SessionUi/Http/SearchController.php',
    'SessionUi/Http/SessionStatusController.php',
    'SessionUi/Http/SetupBannerController.php',
    'SessionUi/Http/TransferOwnershipModalController.php',
    'SessionUi/Http/WidgetSortController.php',
    'SessionUi/Http/WorkspaceDeletionController.php',
    'SessionUi/Http/WorkspaceSectionsController.php',
    'SessionUi/Operations/DeleteAccount.php',
    'SessionUi/Operations/ManagePeople.php',
    'SessionUi/PageShell.php',
    'SessionUi/PageTitle.php',
    'SessionUi/PlaceholderRoutes.php',
    'SessionUi/Search/PeopleSearch.php',
    'SessionUi/Search/Searches.php',
    'SessionUi/Search/SettingsSearch.php',
    'SessionUi/SettingsHome.php',
    'SessionUi/SettingsNav.php',
    'SessionUi/SettingsSections.php',
    'SessionUi/Welcome/Onboarding.php',
];
const IDS = ['core' => 'Core', 'workspaces' => 'Workspaces', 'access' => 'Access', 'settings' => 'Settings', 'shell' => 'Shell', 'session-ui' => 'SessionUi', 'workspace-ui' => 'WorkspaceUi', 'mcp' => 'Mcp', 'notes' => 'Notes', 'finalize' => 'Finalize', 'deliver' => 'Deliver', 'early-access' => 'EarlyAccess'];
const ROOT = __DIR__.'/../src/Features';

function libraryCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo 'PASS '.$message."\n";
}
function libraryRefuses(Closure $operation, string $contains, string $message): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        libraryCheck(str_contains($error->getMessage(), $contains), $message.' ('.$error->getMessage().')');

        return;
    }
    throw new RuntimeException('Expected refusal: '.$message);
}
/**
 * The host UI primitives a set of stub files imports (`@/components/ui/<name>` or `@/components/ui/<name>/<File>`), in the terms of a feature's `requires.host_ui`.
 *
 * @param  array<string, string>  $files  path => bytes
 * @return list<string>
 */
function importedHostUi(array $files): array
{
    $entries = [];
    foreach ($files as $path => $bytes) {
        if (preg_match('/\.(?:vue|ts)\z/', $path)) {
            preg_match_all("/from\s+['\"]@\/components\/ui\/([a-z][a-z0-9-]*(?:\/[A-Za-z][A-Za-z0-9]*\.(?:vue|ts))?)(?:\/index(?:\.ts)?)?['\"]/", $bytes, $matches);
            array_push($entries, ...$matches[1]);
        }
    }
    $entries = array_values(array_unique($entries));
    sort($entries);

    return $entries;
}
/** @return list<string> */
function closure(string $feature, array $seen = []): array
{
    foreach (REQUIRES[$feature] as $required) {
        if (! in_array($required, $seen, true)) {
            $seen[] = $required;
            $seen = closure($required, $seen);
        }
    }

    return $seen;
}
/** @return list<string> Features a file may use: its own and its closure, plus <Other> and its closure under Integrations/<Other>. */
function allowed(string $relative): array
{
    $parts = explode('/', $relative);
    $allowed = [$parts[0], ...closure($parts[0])];
    if (in_array($relative, SESSION_UI_WORKSPACE_FILES, true)) {
        array_push($allowed, 'WorkspaceUi', ...closure('WorkspaceUi'));
    }
    if (($parts[1] ?? null) === 'Integrations' && isset($parts[2], REQUIRES[$parts[2]])) {
        array_push($allowed, $parts[2], ...closure($parts[2]));
    }

    return $allowed;
}
/** @return list<string> */
function phpViolations(string $relative, string $source): array
{
    $allowed = allowed($relative);
    $namespace = '';
    $inUse = false;
    $names = [];
    $tokens = PhpToken::tokenize($source);
    foreach ($tokens as $index => $token) {
        if ($token->is(T_NAMESPACE)) {
            $namespace = trim($tokens[$index + 2]->text ?? '');
        } elseif ($token->is(T_USE)) {
            $inUse = true;
        } elseif ($token->text === ';') {
            $inUse = false;
        } elseif ($token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && ($tokens[$index - 2]->id ?? null) !== T_NAMESPACE) {
            $name = ltrim($token->text, '\\');
            if (! $inUse && $token->is(T_NAME_QUALIFIED) && ! str_starts_with($name, 'Tey\\Kit\\') && ! str_starts_with($name, 'App\\')) {
                $name = $namespace.'\\'.$name;
            }
            $names[] = $name;
        }
    }
    $violations = [];
    foreach (array_unique($names) as $name) {
        // A feature never reaches into the host app, the composition root or the kit's lifecycle classes.
        if (str_starts_with($name, 'App\\')) {
            $violations[] = $relative.' uses '.$name;

            continue;
        }
        // Tey\Kit\Mail is a feature-neutral library (the mail composer and its scanner), with no lifecycle or composition-root reach.
        if (! str_starts_with($name, 'Tey\\Kit\\') || str_starts_with($name, 'Tey\\Kit\\Mail\\')) {
            continue;
        }
        $segments = explode('\\', $name);
        if (! ($segments[2] === 'Features' && isset($segments[4], REQUIRES[$segments[3]]) && in_array($segments[3], $allowed, true))) {
            $violations[] = $relative.' uses '.$name;
        }
    }

    return $violations;
}
/** @return list<string> Paths relative to src/Features, one directory deep or more. */
function featureFiles(): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT, FilesystemIterator::SKIP_DOTS)) as $file) {
        $relative = substr($file->getPathname(), strlen(ROOT) + 1);
        if ($file->getExtension() === 'php' && str_contains($relative, '/')) {
            $files[] = $relative;
        }
    }
    sort($files);

    return $files;
}
function registryFor(array $features, array $config = []): Registry
{
    Container::getInstance()->instance('config', new Repository(['kit' => $config]));

    return FeaturesServiceProvider::registry(FeaturesServiceProvider::selected($features));
}

try {
    // The graph.
    foreach (array_keys(REQUIRES) as $feature) {
        libraryCheck(! in_array($feature, closure($feature), true), $feature.' does not require itself');
    }
    $directories = array_map('basename', array_values(array_filter(glob(ROOT.'/*'), 'is_dir')));
    sort($directories);
    $expected = array_keys(REQUIRES);
    sort($expected);
    libraryCheck($directories === $expected, 'src/Features has one directory per starter feature');
    $declared = [];
    foreach (FeaturesServiceProvider::FEATURES as $id => [, $requires]) {
        $declared[IDS[$id]] = array_map(fn (string $required): string => IDS[$required], $requires);
    }
    $starter = REQUIRES;
    ksort($declared);
    ksort($starter);
    libraryCheck(array_keys(FeaturesServiceProvider::FEATURES) === array_keys(IDS) && $declared === $starter, 'the provider graph is the starter arch graph, in canonical order');

    // Every feature file uses only the features it requires.
    $files = featureFiles();
    $violations = [];
    foreach ($files as $relative) {
        array_push($violations, ...phpViolations($relative, file_get_contents(ROOT.'/'.$relative)));
    }
    libraryCheck(count($files) > 50, 'the graph check scans '.count($files).' feature files');
    libraryCheck($violations === [], 'feature files use only required features'.($violations === [] ? '' : ': '.implode('; ', $violations)));
    libraryCheck(
        phpViolations('SessionUi/Operations/Bad.php', "<?php\nnamespace Tey\\Kit\\Features\\SessionUi\\Operations;\nuse Tey\\Kit\\Features\\Mcp\\Context;\nuse Tey\\Kit\\Features\\Access\\Access;\nfinal class Bad { public function a() { return [\\Tey\\Kit\\Features\\FeaturesServiceProvider::class, \\Tey\\Kit\\Blueprint::class, \\App\\Models\\User::class, Models\\Note::class]; } }")
        === ['SessionUi/Operations/Bad.php uses Tey\\Kit\\Features\\Mcp\\Context', 'SessionUi/Operations/Bad.php uses Tey\\Kit\\Features\\Access\\Access', 'SessionUi/Operations/Bad.php uses Tey\\Kit\\Features\\FeaturesServiceProvider', 'SessionUi/Operations/Bad.php uses Tey\\Kit\\Blueprint', 'SessionUi/Operations/Bad.php uses App\\Models\\User'],
        'the graph check catches a feature (session-ui reaching access), the composition root, a kit class and a host class',
    );
    libraryCheck(phpViolations('SessionUi/Integrations/Mcp/Good.php', "<?php\nnamespace Tey\\Kit\\Features\\SessionUi\\Integrations\\Mcp;\nuse Tey\\Kit\\Features\\Mcp\\Context;\nfinal class Good {}") === [], 'an integration may use the feature it integrates with');
    libraryCheck(phpViolations('Core/Bad.php', "<?php\nnamespace Tey\\Kit\\Features\\Core;\nuse Tey\\Kit\\Features\\Workspaces\\Models\\Workspace;\nfinal class Bad {}") === ['Core/Bad.php uses Tey\\Kit\\Features\\Workspaces\\Models\\Workspace'], 'core may not use workspaces');

    // Every class autoloads under the dev dependencies.
    $classes = 0;
    foreach ($files as $relative) {
        if (str_contains($relative, '/routes/')) {
            continue;
        }
        $class = 'Tey\\Kit\\Features\\'.str_replace('/', '\\', substr($relative, 0, -4));
        libraryCheck(class_exists($class) || interface_exists($class) || trait_exists($class), $class.' autoloads');
        $classes++;
    }
    libraryCheck(class_exists(FeaturesServiceProvider::class), 'the composition root autoloads ('.$classes.' feature classes)');

    // Selections are validated before anything registers.
    libraryCheck(FeaturesServiceProvider::selected(null) === [] && FeaturesServiceProvider::selected([]) === [], 'no adopted features registers nothing');
    libraryCheck(FeaturesServiceProvider::selected(['mcp', 'access', 'workspaces', 'core']) === ['core', 'workspaces', 'access', 'mcp'], 'a selection is kept in canonical order');
    libraryRefuses(fn () => FeaturesServiceProvider::selected(['core', 'workspaces', 'mcp']), 'Feature mcp requires feature access', 'a missing requirement refuses');
    libraryRefuses(fn () => FeaturesServiceProvider::selected(['core', 'foundation']), 'Unknown feature: foundation', 'an unknown feature refuses');
    libraryRefuses(fn () => FeaturesServiceProvider::selected(['core', 'core']), 'once', 'a duplicate refuses');
    libraryCheck(FeaturesServiceProvider::selected(['core', 'shell']) === ['core', 'shell'], 'shell needs only core');
    libraryRefuses(fn () => FeaturesServiceProvider::selected(['shell']), 'Feature shell requires feature core', 'shell without core refuses');
    libraryCheck(FeaturesServiceProvider::selected(['core', 'workspaces', 'access', 'session-ui']) === ['core', 'workspaces', 'access', 'shell', 'session-ui'], 'a selection from before the split (session-ui without shell) carries shell');
    libraryCheck(FeaturesServiceProvider::selected(['core', 'session-ui']) === ['core', 'shell', 'session-ui'], 'session-ui needs only core and shell (carried)');
    libraryRefuses(fn () => FeaturesServiceProvider::selected(['session-ui']), 'Feature session-ui requires feature core', 'carrying shell loosens no other requirement');

    // Slugs: lowercase letters, digits and single hyphens between them; no reserved list, because the `@` marks the tenant.
    foreach (['acme', 'acme-co', 'a1', '42', 'login', 'workspaces', 'admin'] as $slug) {
        libraryCheck(Slugs::valid($slug), $slug.' is a valid slug');
    }
    foreach (['', 'Acme', '-acme', 'acme-', 'a--b', 'a_b', 'a b', 'a/b', '@acme', str_repeat('a', 64)] as $slug) {
        libraryCheck(! Slugs::valid($slug), '"'.$slug.'" is not a valid slug');
    }

    // The whole selection contributes exactly what the starter's FeatureProvider did.
    $all = registryFor(array_keys(IDS));
    libraryCheck(array_map(fn (array $route): array => [basename($route['file']), $route['group']], $all->routeFiles()) === [['workspaces.php', 'web'], ['connections.php', 'web'], ['mcp.php', null], ['settings.php', 'web'], ['session.php', 'web'], ['kit-session.php', 'web'], ['workspace.php', 'web'], ['notes.php', 'web'], ['finalize.php', 'web'], ['deliver.php', 'web'], ['deliver-guest.php', 'web'], ['early-access.php', 'web']], 'route files load in the starter order (session-ui\'s split in two, the sign-in and GET /kit/session then the workspace pages), then notes, then finalize, then deliver');
    libraryCheck(array_map(fn (array $route): bool => is_file($route['file']), $all->routeFiles()) === array_fill(0, 12, true), 'every route file ships in the library');
    libraryCheck(array_map(fn (string $tool): string => class_basename($tool), $all->configuredMcpTools()) === ['ReadRun', 'ListWorkspaces', 'ReadSettings', 'UpdateSettings', 'ReadMailIdentity', 'ReadSetup', 'ListNotes', 'ReadNote', 'WriteNote', 'DeleteNote', 'ReadFinalizeGate', 'ConfirmFinalizeStep', 'FinalizeSubject', 'UnfinalizeSubject', 'ReadDeliveries', 'PreviewDelivery', 'SendDelivery', 'ResendDelivery', 'CancelDelivery', 'RevokeDeliveryLink', 'ReadDashboard', 'SearchWorkspace'], 'MCP tools are runs_read (listed only while a queued tool is), workspaces_list (listed only for a multi-workspace connection), the starter tools in order, then the notes tools, then the finalize tools, then the dashboard and search read tools the composition root adds');
    libraryCheck($all->navigationLinks() === [['ability' => 'dashboard.read', 'label' => 'Dashboard', 'suffix' => '', 'group' => 'workspace', 'order' => -10, 'active' => '', 'slot' => 'primary', 'visible' => null], ['ability' => 'notes.read', 'label' => 'Notes', 'suffix' => 'notes', 'group' => 'workspace', 'order' => 10, 'active' => null, 'slot' => 'primary', 'visible' => null]], 'the nav is the Dashboard, then Notes: settings is a landing page, not a nav slot');
    libraryCheck(array_map(fn (array $section): string => $section['key'].'/'.$section['group'], $all->settingsSections('workspace')) === ['general/Workspace', 'email/Workspace', 'people/Workspace', 'setup/Workspace', 'platform-mail/Platform', 'delete/Danger zone'] && array_column($all->settingsSections('workspace'), 'icon') === ['sliders-horizontal', 'mail', 'users', 'gauge', 'mailbox', 'trash-2'] && array_column($all->settingsSections('personal'), 'key') === ['profile', 'password', 'security', 'workspaces', 'delete'] && array_column($all->settingsSections('personal'), 'icon') === ['user', 'key-round', 'shield-check', 'building-2', 'trash-2'], 'the settings sections register by scope, in order, in a Workspace group, then Platform (operators only), then the Danger zone, each with its own icon (the AI assistants page is hidden by default)');
    $sections = (new Registry)->settingsSection('workspace', 'b', 'B', 'b', null, 'G', 5)->settingsSection('workspace', 'a', 'A', 'a', null, 'G', 5)->settingsSection('workspace', 'c', 'C', 'c', 'x.read', 'H', 1)->settingsSection('personal', 'p', 'P', 'p');
    libraryCheck(array_column($sections->settingsSections('workspace'), 'key') === ['c', 'b', 'a'] && array_column($sections->settingsSections('personal'), 'key') === ['p'], 'sections sort by order, then registration, within their scope');
    libraryRefuses(fn () => (new Registry)->settingsSection('team', 'a', 'A', 'a'), 'Unknown settings scope: team', 'an unknown settings scope refuses');
    libraryRefuses(fn () => (new Registry)->settingsSection('workspace', 'Bad Key', 'A', 'a'), 'Invalid settings section key', 'a section key is a slug');
    libraryRefuses(fn () => (new Registry)->settingsSection('workspace', 'a', 'A', 'a')->settingsSection('workspace', 'a', 'A2', 'a'), 'Settings section registered twice', 'a section registers once per scope');
    $placed = (new Registry)->placeSettingsSection('workspace', 'a', 'Hub details', group: 'Hub', order: -1, icon: 'building-2')->settingsSection('workspace', 'b', 'B', 'b', null, 'G', 0)->settingsSection('workspace', 'a', 'A', 'about a', 'x.read', 'Workspace', 5, 'sliders-horizontal')->settingsSection('personal', 'a', 'Personal A', 'p');
    libraryCheck($placed->settingsSections('workspace') === [['scope' => 'workspace', 'key' => 'a', 'label' => 'Hub details', 'description' => 'about a', 'ability' => 'x.read', 'group' => 'Hub', 'order' => -1, 'icon' => 'building-2', 'placeholder' => false, 'link' => null, 'keywords' => []], ['scope' => 'workspace', 'key' => 'b', 'label' => 'B', 'description' => 'b', 'ability' => null, 'group' => 'G', 'order' => 0, 'icon' => null, 'placeholder' => false, 'link' => null, 'keywords' => []]], 'a placement made before its section registers relabels, regroups, reorders and re-icons it, and keeps its key, description and ability');
    libraryCheck($placed->settingsSectionLabel('workspace', 'a') === 'Hub details' && $placed->settingsSectionLabel('personal', 'a') === 'Personal A' && $placed->settingsSectionLabel('workspace', 'z') === null, 'the listed label is the placed one, only in its own scope, and null for a section nothing registers');
    libraryRefuses(fn () => (new Registry)->placeSettingsSection('workspace', 'a', 'A')->placeSettingsSection('workspace', 'a', 'B'), 'Settings section placed twice', 'a section is placed once per scope');
    libraryRefuses(fn () => (new Registry)->placeSettingsSection('team', 'a', 'A'), 'Unknown settings scope: team', 'a placement in an unknown scope refuses');
    libraryCheck((new Registry)->settingsSection('workspace', 'billing', 'Billing', 'b', link: 'billing/invoices')->settingsSections('workspace')[0]['link'] === 'billing/invoices' && (new Registry)->settingsSection('workspace', 'a', 'A', 'a')->settingsSections('workspace')[0]['link'] === null, 'a section keeps its link, or none');
    libraryCheck((new Registry)->settingsSection('personal', 'notifications', 'N', 'n', link: 'notifications/preferences')->settingsSections('personal')[0]['link'] === 'notifications/preferences', 'a personal section may link to a path under /me');
    libraryRefuses(fn () => (new Registry)->settingsSection('personal', 'a', 'A', 'a', link: '/me/a'), 'A settings link', 'a personal link is a path under /me, not an absolute one');
    libraryRefuses(fn () => (new Registry)->settingsSection('workspace', 'a', 'A', 'a', link: '/billing'), 'A settings link', 'a link is a path under the workspace');
    libraryCheck(Tey\Kit\Features\SessionUi\SettingsSections::matches(['label' => 'Door access', 'description' => 'Kisi groups.', 'group' => 'Building'], 'door BUILDING') && ! Tey\Kit\Features\SessionUi\SettingsSections::matches(['label' => 'Door access', 'description' => 'Kisi.', 'group' => 'Building'], 'door café') && ! Tey\Kit\Features\SessionUi\SettingsSections::matches(['label' => 'A', 'description' => 'b', 'group' => 'c'], '  '), 'a section matches when every word is in its label, description or group, and a blank term matches nothing');
    $worded = (new Registry)->settingsSection('workspace', 'connections', 'Agent Integration', 'Connect agents.', keywords: ['MCP', 'api', 'mcp', ' Token '])->placeSettingsSection('workspace', 'connections', keywords: ['Zapier', 'api']);
    libraryCheck($worded->settingsSections('workspace')[0]['keywords'] === ['mcp', 'api', 'token', 'zapier'] && (new Registry)->settingsSection('workspace', 'a', 'A', 'a', keywords: ['X'])->settingsSections('workspace')[0]['keywords'] === ['x'], 'a placement adds its search words to the registered ones, lower-cased and de-duplicated');
    $agents = ['label' => 'Agent Integration', 'description' => 'Connect agents like Claude or ChatGPT to this workspace.', 'group' => 'Workspace', 'keywords' => ['mcp', 'oauth']];
    libraryCheck(Tey\Kit\Features\SessionUi\SettingsSections::matches($agents, 'MCP') && Tey\Kit\Features\SessionUi\SettingsSections::matches($agents, 'oauth claude') && ! Tey\Kit\Features\SessionUi\SettingsSections::matches($agents, 'mcp billing') && ! Tey\Kit\Features\SessionUi\SettingsSections::matches(['label' => 'Agent Integration', 'description' => 'Connect agents.', 'group' => 'Workspace'], 'mcp'), 'a section matches by its search words too, and every word of the term must still match');
    // Every section a landing lists draws its own icon (SettingsSections::distinctIcons()): an app's five sections registered without icons, Agent Integration
    // placed with Email sending's envelope and an unknown name each get a free one their words suggest, else the next free one, never the gear; a section keeps
    // its own icon when it asks first. The result is the browser job's landing fixture (tests/fixtures/settings-landing/appraisal.json); KIT_SETTINGS_LANDING_WRITE=1 rewrites it.
    $card = fn (string $key, string $label, string $group, ?string $icon, array $keywords = []): array => ['key' => $key, 'label' => $label, 'description' => "The {$label} page.", 'group' => $group, 'icon' => $icon, 'keywords' => $keywords, 'badge' => null, 'url' => "/@bench/settings/{$key}"];
    $listed = Tey\Kit\Features\SessionUi\SettingsSections::distinctIcons([
        $card('general', 'General', 'Workspace', 'sliders-horizontal'), $card('email', 'Email sending', 'Workspace', 'mail'), $card('people', 'People', 'Workspace', 'users'), $card('connections', 'Agent Integration', 'Workspace', 'mail', ['mcp', 'integration']),
        $card('types', 'Appraisal types', 'Bench', null), $card('reviewers', 'Reviewers', 'Bench', null), $card('billing', 'Billing', 'Bench', null), $card('branding', 'Branding', 'Bench', 'not-an-icon'), $card('scoring', 'Scoring', 'Bench', null),
        $card('setup', 'Setup', 'Workspace', 'gauge'), $card('delete', 'Delete workspace', 'Danger zone', 'trash-2'),
    ]);
    $icons = array_column($listed, 'icon', 'key');
    libraryCheck(count(array_unique($icons)) === count($icons) && ! in_array('settings', $icons, true) && array_diff(array_values($icons), Registry::ICONS) === [], 'every section on the landing draws its own icon from Registry::ICONS, none the gear (got '.json_encode($icons).')');
    libraryCheck([$icons['general'], $icons['email'], $icons['people'], $icons['setup'], $icons['delete']] === ['sliders-horizontal', 'mail', 'users', 'gauge', 'trash-2'] && $icons['connections'] === 'plug' && $icons['types'] === 'tags' && $icons['billing'] === 'receipt' && $icons['branding'] === 'palette', 'a section keeps its own icon; a taken, missing or unknown one is suggested by its words: Agent Integration a plug, Appraisal types tags, Billing a receipt, Branding a palette');
    libraryCheck(Tey\Kit\Features\SessionUi\SettingsSections::distinctIcons([$card('a', 'A', 'G', 'settings'), $card('b', 'B', 'G', 'settings')])[0]['icon'] === 'settings' && Tey\Kit\Features\SessionUi\SettingsSections::distinctIcons($listed) === $listed, 'the gear stays where a section asks for it first, and a distinct list comes back unchanged');
    $landing = json_encode(Tey\Kit\Features\SessionUi\SettingsSections::grouped($listed), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    $fixture = dirname(__DIR__).'/tests/fixtures/settings-landing/appraisal.json';
    if (getenv('KIT_SETTINGS_LANDING_WRITE')) {
        file_put_contents($fixture, $landing);
    }
    libraryCheck(is_file($fixture) && file_get_contents($fixture) === $landing, 'the browser job\'s landing fixture is this landing (tests/fixtures/settings-landing/appraisal.json)');
    $ordered = (new Registry)->navigation('b.read', 'B', 'b', order: 5)->navigation('a.read', 'A', 'a', slot: 'user-menu', group: 'account', active: 'a/*')->navigation('c.read', 'C', 'c', order: 5);
    libraryCheck(array_column($ordered->navigationLinks(), 'suffix') === ['a', 'b', 'c'] && $ordered->navigationLinks()[0]['active'] === 'a/*' && $ordered->navigationLinks()[0]['group'] === 'account', 'navigation sorts by order, then registration, and keeps its group and active pattern');
    $listed = (new Registry)->navigation('a.read', 'A', 'a', active: ['a/*', 'route:a.*'])->modulePage('a', 'a.read', 'P', 'a/p', active: ['a/p*', 'route:a.p.*']);
    libraryCheck($listed->navigationLinks()[0]['active'] === ['a/*', 'route:a.*'] && $listed->modulePages('a')[0]['active'] === ['a/p*', 'route:a.p.*'], 'navigation and module pages keep an active list');
    libraryRefuses(fn () => (new Registry)->navigation('a.read', 'A', 'a', active: []), 'non-empty list', 'an empty active list refuses');
    libraryRefuses(fn () => (new Registry)->modulePage('a', 'a.read', 'P', 'a/p', active: ['a/*', 'route:']), 'route:<name pattern>', 'a bare route: entry refuses');
    libraryRefuses(fn () => (new Registry)->navigation('a.read', 'A', 'a', slot: 'settings'), 'Unknown navigation slot: settings', 'an unknown navigation slot refuses');
    libraryCheck($all->tokenScopes() === ['mcp:use' => 'Act as you in the workspaces you approve, with what your role there allows', 'mcp:act' => 'Act as you in the workspaces you approve', 'settings.read' => 'Read workspace settings', 'settings.write' => 'Update workspace settings', 'dashboard.read' => 'Read the workspace dashboard', 'search.read' => 'Search the workspace', 'notes.read' => 'Read workspace notes', 'notes.write' => 'Create, change and delete your workspace notes', 'finalize.read' => 'Read finalize checklists', 'finalize.confirm' => 'Confirm finalize steps', 'finalize.certify' => 'Certify and finalize', 'finalize.unfinalize' => 'Un-finalize, with a reason', 'deliver.read' => 'Read deliveries and preview them', 'deliver.send' => 'Send, schedule and cancel deliveries', 'deliver.resend' => 'Resend deliveries and revoke their links'], 'token scopes are the starter scopes, then session-ui\'s dashboard.read, then notes\'');
    libraryCheck($all->workspaceCapabilities() === ['workspace.settings', 'workspace.dashboard', 'workspace.search', 'workspace.notes', 'workspace.finalize', 'workspace.deliver'], 'capabilities are the starter capabilities, with search (off unless switched on), then notes');
    libraryCheck($all->abilityMap() === ['connections.manage' => 'workspace.settings', 'settings.read' => 'workspace.settings', 'settings.write' => 'workspace.settings', 'dashboard.read' => 'workspace.dashboard', 'members.manage' => 'workspace.settings', 'search.read' => 'workspace.search', 'notes.read' => 'workspace.notes', 'notes.write' => 'workspace.notes', 'notes.moderate' => 'workspace.notes', 'finalize.read' => 'workspace.finalize', 'finalize.confirm' => 'workspace.finalize', 'finalize.certify' => 'workspace.finalize', 'finalize.unfinalize' => 'workspace.finalize', 'deliver.read' => 'workspace.deliver', 'deliver.send' => 'workspace.deliver', 'deliver.resend' => 'workspace.deliver'], 'each ability is gated by the capability Access used to hard-code');
    $statuses = ['workspace_not_found' => 404, 'workspace_mismatch' => 404, 'account_inactive' => 403, 'verification_required' => 403, 'admission_required' => 403, 'permission_denied' => 403, 'intent_conflict' => 409, 'unknown_arguments' => 422, 'capability_unavailable' => 404, 'entitlement_required' => 403, 'connection_denied' => 403, 'connection_intent_conflict' => 409, 'connection_revoked' => 409, 'connection_active' => 409, 'stale_settings' => 409];
    libraryCheck(array_filter($statuses, fn (int $status, string $code): bool => $all->status($code) !== $status, ARRAY_FILTER_USE_BOTH) === [] && $all->status('unregistered') === null, 'every starter error code keeps its status');
    libraryCheck(str_starts_with((string) $all->message('stale_settings'), 'These settings changed'), 'stale messages are kept');
    libraryCheck(count($all->provisioners()) === 1 && $all->errorPage() !== null, 'settings provisions and session-ui renders error pages');

    // Partial selections contribute only their own seams; optional integrations need both sides.
    $auth = registryFor(['core', 'workspaces', 'access', 'session-ui']);
    libraryCheck(array_map(fn (array $route): string => basename($route['file']), $auth->routeFiles()) === ['workspaces.php', 'session.php', 'kit-session.php'] && $auth->navigationLinks() === [] && $auth->errorPage() !== null && $auth->widgets() === [] && ! isset($auth->abilityMap()['dashboard.read']) && $auth->adopts('session-ui') && ! $auth->adopts('workspace-ui'), 'session-ui alone (auth-only) registers its sign-in routes, GET /kit/session and the kit\'s error page, and no workspace pages, navigation, widgets or dashboard ability');
    $named = registryFor(['core', 'workspaces', 'access', 'shell', 'session-ui', 'workspace-ui'], ['routes' => ['session-ui' => ['name' => 'kit.', 'prefix' => 'k', 'middleware' => ['robots']], 'workspace-ui' => ['name' => 'other.']]]);
    $options = array_column(array_map(fn (array $route): array => [basename($route['file']), $route['options']], $named->routeFiles()), 1, 0);
    libraryCheck($options['session.php']['name'] === 'kit.' && $options['workspace.php'] === $options['session.php'], 'workspace-ui\'s routes keep session-ui\'s `kit.routes.session-ui` options, as before the split');
    libraryCheck($options['kit-session.php'] === ['prefix' => '', 'middleware' => ['robots'], 'name' => ''], 'the session check (/session, and the deprecated /kit/session) takes session-ui\'s middleware but never its prefix or name ('.json_encode($options['kit-session.php']).')');
    $workspaces = registryFor(['core', 'workspaces']);
    libraryCheck($workspaces->mcpTools() === [] && $workspaces->navigationLinks() === [] && $workspaces->abilityMap() === [] && $workspaces->errorPage() === null && count($workspaces->routeFiles()) === 1, 'core and workspaces alone register one route file and no tools, abilities or pages');
    $settings = registryFor(['core', 'workspaces', 'access', 'settings']);
    libraryCheck($settings->mcpTools() === [] && $settings->capabilityFor('settings.write') === 'workspace.settings' && $settings->capabilityFor('connections.read') === null, 'settings without mcp registers no tools, and connection abilities stay unknown');
    $mcpOnly = registryFor(['core', 'workspaces', 'access', 'mcp']);
    libraryCheck($mcpOnly->configuredMcpTools() === [ReadRun::class, Tey\Kit\Features\Mcp\Tools\ListWorkspaces::class] && $mcpOnly->mcpTools() === [], 'mcp without settings registers only runs_read and workspaces_list, which with no other tool it never serves');
    libraryCheck(! in_array(ReadRun::class, $all->mcpTools(), true), "with no queued tool, mcpTools() (the server's list, calls, consent, an app's index) leaves runs_read out");
    Container::getInstance()->instance(Registry::class, $mcpOnly);
    libraryCheck(WorkspaceConnection::grantableScopes() === [], 'a connection can be granted only adopted abilities (and acts-as-me only alongside them)');
    Container::getInstance()->instance(Registry::class, $all);
    libraryCheck(WorkspaceConnection::grantableScopes() === ['mcp:act', 'settings.read', 'settings.write', 'dashboard.read', 'search.read', 'notes.read', 'notes.write', 'finalize.read', 'finalize.confirm', 'finalize.certify', 'finalize.unfinalize', 'deliver.read', 'deliver.send', 'deliver.resend'] && WorkspaceConnection::baseAbility() === 'settings.read', 'with every feature the grantable scopes and base ability are the starter ones');

    // Route options come from kit.routes.<feature>.
    $configured = registryFor(['core', 'workspaces', 'access', 'settings', 'mcp'], ['routes' => ['mcp' => ['enabled' => false], 'settings' => ['prefix' => 'app', 'middleware' => ['verified'], 'name' => 'kit.']]]);
    $routes = array_map(fn (array $route): array => [basename($route['file']), $route['options']], $configured->routeFiles());
    libraryCheck($routes === [['workspaces.php', ['prefix' => '', 'middleware' => [], 'name' => '']], ['settings.php', ['prefix' => 'app', 'middleware' => ['verified'], 'name' => 'kit.']]], 'a disabled feature loads no routes, and prefix, middleware and name are passed through');
    libraryCheck(count($configured->settingsSections('workspace')) === 4 && $configured->capabilityFor('settings.read') === 'workspace.settings', 'disabling routes keeps the rest of the feature');

    // The registry fails closed.
    $empty = new Registry;
    libraryRefuses(fn () => $empty->guardConnection(new Principal(1, 2), (object) ['id' => 1], 'settings.read'), 'connection_denied', 'a delegated principal with no connection feature is refused');
    libraryCheck($empty->capabilityFor('settings.read') === null, 'an ability no feature declares has no capability');
    libraryRefuses(fn () => (new Registry)->abilities(['a.read' => 'x'])->abilities(['a.read' => 'y']), 'Conflicting capability', 'an ability cannot be gated by two capabilities');
    libraryRefuses(fn () => (new Registry)->connectionGuard(fn () => null)->connectionGuard(fn () => null), 'already registered', 'a second connection guard refuses');
    libraryRefuses(fn () => (new Registry)->errorPages(fn () => null)->errorPages(fn () => null), 'already registered', 'a second error page renderer refuses');

    // The consent screen is the mcp feature's Inertia page now, not a library view.
    libraryCheck(! is_dir(dirname(__DIR__).'/resources/views/mcp') && is_file(dirname(__DIR__).'/resources/features/mcp/pages/Mcp/Authorize/Page.vue.stub'), 'the consent screen ships as the mcp feature\'s Mcp/Authorize page');
    // The brand: footer lines from config, and the placeholders still in place.
    $placeholders = Brand::placeholders();
    $defaults = (require dirname(__DIR__).'/config/kit.php')['brand'];
    Container::getInstance()->instance('config', new Repository(['app' => ['name' => 'Placeholder'], 'kit' => ['brand' => $defaults]]));
    libraryCheck(Brand::name() === 'Placeholder' && in_array('brand.accent', Brand::placeholders(), true) && array_diff(['brand.legal_name', 'brand.postal_address', 'brand.support_email'], Brand::placeholders()) === [], 'the default brand is all placeholders, the operator\'s legal name, address and support contact included');
    libraryCheck(Brand::webFooter()['credit'] === '', 'the default brand credits no one on the web: credit_org defaults to null');
    Container::getInstance()->instance('config', new Repository(['app' => ['name' => 'A Product'], 'kit' => ['brand' => [...$defaults, 'logomark' => '/mark.svg', 'accent' => '#0f766e', 'hello_email' => 'hello@a.test', 'support_email' => 'help@a.test', 'privacy_email' => 'privacy@a.test', 'mail_from_address' => 'updates@a.test', 'legal_name' => 'A Ltd', 'postal_address' => '1 Street', 'terms_url' => '/t', 'privacy_url' => '/p', 'credit_org' => 'A Studio', 'credit_for' => 'A Client']]]));
    libraryCheck(Brand::placeholders() === [] && Brand::webFooter() === ['identity' => '© '.now()->year.' A Product', 'credit' => 'Built by A Studio, for A Client', 'links' => [['label' => 'Terms', 'url' => '/t'], ['label' => 'Privacy', 'url' => '/p'], ['label' => 'Privacy requests', 'url' => 'mailto:privacy@a.test']]], 'a configured brand has no placeholders, and the web footer is identity, credit and legal links');
    config(['kit.brand.copyright' => false]);
    libraryCheck(! str_contains(json_encode(Brand::webFooter()), '©'), 'kit.brand.copyright false leaves the © out of the footer');
    Container::getInstance()->instance('config', new Repository([]));
    foreach (['html/message', 'html/header', 'html/footer', 'html/button', 'text/message', 'text/footer'] as $view) {
        libraryCheck(is_file(dirname(__DIR__).'/resources/views/mail/'.$view.'.blade.php'), 'the branded mail view '.$view.' ships');
    }
    // Rule 21, cruddy controllers: only the seven resource actions (or one __invoke), and grouped controller routes, never flat tuples.
    foreach (glob(ROOT.'/*/Http/*Controller.php') as $file) {
        preg_match_all('/public function (\w+)\(/', (string) file_get_contents($file), $methods);
        libraryCheck(array_diff($methods[1], ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy', '__invoke', '__construct', 'middleware']) === [], basename($file).' has only resource actions');
    }
    foreach (glob(ROOT.'/*/routes/*.php') as $file) {
        libraryCheck(! preg_match("/\\[\\s*[\\w\\\\]+::class\\s*,\\s*'\\w+'\\s*\\]/", (string) file_get_contents($file)), basename($file).' groups its controller routes (no flat tuples)');
    }
    foreach (['Access/Operations/ComplimentaryAccess', 'Mcp/Operations/WorkspaceConnection', 'Settings/Operations/WorkspaceProfile', 'Workspaces/Operations/AcceptWorkspaceInvitation', 'Workspaces/Operations/ProvisionWorkspace'] as $operation) {
        libraryCheck(str_contains((string) file_get_contents(ROOT.'/'.$operation.'.php'), 'use AsAction;'), $operation.' is a laravel-actions action');
    }
    // Each feature's stubs import from the host's `@/components/ui` only what its `host_ui` declares, and nothing from `@/lib/utils`.
    foreach (glob(dirname(__DIR__).'/resources/features/*/feature.json') as $manifestFile) {
        $manifest = json_decode((string) file_get_contents($manifestFile), true, 512, JSON_THROW_ON_ERROR);
        $stubs = array_map(fn (array $entry): string => (string) file_get_contents(dirname($manifestFile).'/'.$entry['stub']), $manifest['files']);
        // core's shared components load from the package (resources/js/components/Kit); core still declares what they need.
        if ($manifest['id'] === 'core') {
            $components = dirname(__DIR__).'/resources/js/components/Kit';
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($components, FilesystemIterator::SKIP_DOTS)) as $component) {
                $stubs['resources/js/components/Kit/'.substr($component->getPathname(), strlen($components) + 1)] = (string) file_get_contents($component->getPathname());
            }
        }
        foreach ($stubs as $path => $stub) {
            libraryCheck(! str_contains($stub, "'@/lib/utils'") && ! str_contains($stub, '"@/lib/utils"'), $manifest['id'].' '.$path.' imports nothing from the host\'s @/lib/utils (the kit ships its own cn)');
            // The host declares only @inertiajs/vue3 (which pins its own core): a stub importing @inertiajs/core is an undeclared import (pnpm cannot resolve it), so the kit's types are its own (Kit/types.ts).
            libraryCheck(preg_match('/(?:from\s+|import\s*\(\s*)[\'"]@inertiajs\/core[\'"]/', $stub) !== 1, $manifest['id'].' '.$path.' imports nothing from @inertiajs/core');
        }
        $declared = $manifest['requires']['host_ui'] ?? [];
        sort($declared);
        $imported = importedHostUi($stubs);
        libraryCheck($imported === $declared, $manifest['id'].' declares in host_ui exactly the @/components/ui primitives its stubs import (imported: '.implode(', ', $imported).'; declared: '.implode(', ', $declared).')');
    }
    libraryCheck(importedHostUi(['x.vue' => "import { Button } from '@/components/ui/button';\nimport { Sheet } from '@/components/ui/sheet';"]) !== ['button'], 'the host_ui convention check sees an undeclared primitive (a stub importing sheet would fail it)');
    libraryCheck(preg_match('/(?:from\s+|import\s*\(\s*)[\'"]@inertiajs\/core[\'"]/', "import type { Method } from '@inertiajs/core';") === 1 && preg_match('/(?:from\s+|import\s*\(\s*)[\'"]@inertiajs\/core[\'"]/', '// no stub imports @inertiajs/core') !== 1, 'the @inertiajs/core check sees an import, and not a mention in a comment');
    // `artisan` runs with Collision's adapter bound as the exception handler, which has no `dontReportWhen`/`renderable`: booting must not call them.
    $adapterApp = new Application(dirname(__DIR__));
    $adapterApp->instance(ExceptionHandler::class, new class implements ExceptionHandler
    {
        public function report(Throwable $e): void {}

        public function shouldReport(Throwable $e): bool
        {
            return false;
        }

        public function render($request, Throwable $e): Response
        {
            return new Response;
        }

        public function renderForConsole($output, Throwable $e): void {}
    });
    (new CoreProvider($adapterApp))->boot();
    libraryCheck(true, 'the core provider boots under a console exception handler that is not the framework\'s');
    // A bare class name in a TypeScript docblock resolves against global classes first, and laravel-actions aliases a global
    // `Action`, so generated types read `undefined` in a host that has it. The kit's docblocks name Action fully qualified.
    $bare = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src', FilesystemIterator::SKIP_DOTS)) as $file) {
        foreach (file($file->getPathname()) as $number => $line) {
            if (preg_match('/@(param|return|var)\b/', $line) && preg_match('/(?<![\\\\\w])Action\b/', $line)) {
                $bare[] = substr($file->getPathname(), strlen(dirname(__DIR__)) + 1).':'.($number + 1);
            }
        }
    }
    libraryCheck($bare === [], 'docblocks name Action fully qualified, so generated types resolve beside a global Action alias'.($bare === [] ? '' : ': '.implode(', ', $bare)));
    // Checklist rows: a state outside the five is refused when the row is built, so a typo never reaches a client that would draw it as pending.
    $row = new ChecklistItem('rendering', 'Rendering the PDF', 'active', action: new ChecklistAction('Retry', name: 'retry'));
    libraryCheck([$row->key, $row->state, $row->detail, $row->reason, $row->required, $row->action?->name, $row->action?->url] === ['rendering', 'active', null, null, true, 'retry', null], 'a checklist row carries the ChecklistItem fields the component reads, required by default');
    libraryRefuses(fn () => new ChecklistItem('saving', 'Saving', 'finished'), 'state is one of', 'a checklist row refuses an unknown state');
    require __DIR__.'/ControllerRedirectCheck.php';
    echo "Library and isolated controller/route checks only; no consumer app, database, middleware, browser or MCP transport.\n";
} catch (Throwable $error) {
    fwrite(STDERR, (string) $error."\n");
    exit(1);
}
