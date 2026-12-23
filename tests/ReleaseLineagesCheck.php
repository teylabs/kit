<?php

// bin/release-lineages.php: the release-notes line naming the lineages whose src/Catalog.php pin changed, checked on made-up catalogs and a made-up repository.
require dirname(__DIR__).'/bin/release-lineages.php';

function releaseLineagesCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo "PASS {$message}\n";
}

$pin = fn (string $seed): string => 'sha256:'.hash('sha256', $seed);
$catalog = function (array $pins) use ($pin): string {
    $rows = implode('', array_map(fn (string $id, string $seed): string => "        '{$id}' => '".$pin($seed)."',\n", array_keys($pins), $pins));

    return "<?php\n\nfinal readonly class Catalog\n{\n    private const FEATURES = [\n{$rows}    ];\n\n    private const BASE = '".$pin('base')."';\n}\n";
};
$v1 = ['core' => 'core-1', 'shell' => 'shell-1', 'workspace-ui' => 'ui-1', 'notes' => 'notes-1'];
$block = fn (array $base, array $head): string => releaseLineagesBlock(releaseLineagePins($catalog($base)), releaseLineagePins($catalog($head)));
$run = function (string $script, array $arguments): array {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' '.implode(' ', array_map('escapeshellarg', $arguments)).' 2>&1', $output, $code);

    return [$code, implode("\n", $output)];
};

$repo = sys_get_temp_dir().'/kit-release-lineages-'.bin2hex(random_bytes(6));
$git = function (string $command) use ($repo): void {
    exec('git -C '.escapeshellarg($repo).' -c user.name=Check -c user.email=check@example.test '.$command.' 2>&1', $output, $code);
    if ($code !== 0) {
        throw new RuntimeException("git {$command}: ".implode("\n", $output));
    }
};

try {
    releaseLineagesCheck(releaseLineagePins($catalog($v1)) === ['core' => $pin('core-1'), 'shell' => $pin('shell-1'), 'workspace-ui' => $pin('ui-1'), 'notes' => $pin('notes-1')], 'the pins are read from FEATURES in order, and BASE is not a lineage');
    releaseLineagesCheck($block($v1, $v1) === 'Features affected: none.', 'unchanged pins say no feature is affected');
    releaseLineagesCheck($block($v1, array_replace($v1, ['shell' => 'shell-2'])) === 'Features affected: shell', 'one changed pin names that feature only');
    // Changed in the reverse of canonical order, so a list that follows the change order (or the alphabet) fails.
    releaseLineagesCheck($block($v1, array_replace($v1, ['notes' => 'notes-2', 'workspace-ui' => 'ui-2', 'core' => 'core-2'])) === 'Features affected: core, workspace-ui, notes', 'several changed pins are named in canonical order, unchanged ones left out');
    releaseLineagesCheck($block($v1, $v1 + ['deliver' => 'deliver-1']) === 'New features: deliver', 'a new feature is listed as new, not as an update');
    releaseLineagesCheck($block($v1, array_replace($v1, ['core' => 'core-2']) + ['deliver' => 'deliver-1']) === "Features affected: core\nNew features: deliver", 'a changed and a new feature get a line each');
    $refused = false;
    try {
        releaseLineagePins("<?php\n\nfinal class Catalog {}\n");
    } catch (UnexpectedValueException) {
        $refused = true;
    }
    releaseLineagesCheck($refused, 'a src/Catalog.php without FEATURES pins is refused, never read as no change');

    // The release's CHANGELOG.md section may already carry the line (a change to core's classes moves no pin): it is kept, and nothing is put above it.
    $notes = function (array $base, array $head, string $section) use ($catalog): ?string {
        try {
            return releaseLineagesNotes(releaseLineagePins($catalog($base)), releaseLineagePins($catalog($head)), $section);
        } catch (UnexpectedValueException) {
            return null;
        }
    };
    $section = fn (string $lines): string => "## v0.2.0\n\n{$lines}\n\n### Fixed\n\n- **A fix.**\n  Features affected: shell\n";
    releaseLineagesCheck($notes($v1, $v1, $section('Features affected: core')) === '', "a section naming features whose pins didn't move keeps its line: nothing is added, not 'none'");
    releaseLineagesCheck($notes($v1, array_replace($v1, ['shell' => 'shell-2']), $section('Features affected: core, shell. Config: none.')) === '', 'a section that names the changed pin keeps its line');
    releaseLineagesCheck($notes($v1, array_replace($v1, ['shell' => 'shell-2']), $section('Features affected: none (no pins move). Config: none.')) === null, "a section saying none while a pin changed is refused, though an entry's own line names it");
    releaseLineagesCheck($notes($v1, array_replace($v1, ['notes' => 'notes-2']), $section('Features affected: core, workspace-ui')) === null, 'a section leaving out one changed pin is refused');
    releaseLineagesCheck($notes($v1, $v1 + ['deliver' => 'deliver-1'], $section('Features affected: core')) === null, 'a section without a New features line naming a new feature is refused');
    releaseLineagesCheck($notes($v1, $v1 + ['deliver' => 'deliver-1'], $section('New features: deliver. Features affected: none re-pinned.')) === '', 'a section naming the new feature keeps its lines');
    // As v0.156.1's line reads: each feature with its note in parentheses, so the features after the first note count too.
    releaseLineagesCheck($notes($v1, array_replace($v1, ['workspace-ui' => 'ui-2', 'notes' => 'notes-2']), $section('Features affected: core (re-pinned `sha256:aa…` → `sha256:bb…`: `Page.vue` (the list)), workspace-ui (re-pinned: a page) and notes (provider only). Config: none.')) === '', 'features named after a parenthesised note count too');
    releaseLineagesCheck($notes($v1, array_replace($v1, ['shell' => 'shell-2']), $section('Features affected: core (re-pinned; shell stays as it was). Config: none.')) === null, 'a feature named only inside a note is not named');
    releaseLineagesCheck($notes($v1, array_replace($v1, ['shell' => 'shell-2']), $section('A patch release.')) === 'Features affected: shell', "an entry's indented line is not the section's: the computed line is added");
    releaseLineagesCheck(releaseLineagesSection("# Changelog\n\n## Unreleased\n\nFeatures affected: core\n\n## v0.1.0\n\nFeatures affected: shell\n") === "## Unreleased\n\nFeatures affected: core\n\n", 'the release section is the first one, not an older release');

    // The command: with no refs it compares HEAD with the newest release before it, also when HEAD carries its own release tag.
    mkdir($repo.'/bin', 0700, true);
    mkdir($repo.'/src');
    copy(dirname(__DIR__).'/bin/release-lineages.php', $repo.'/bin/release-lineages.php');
    $git('init -q -b main');
    $commit = function (array $pins, string $message) use ($repo, $catalog, $git): void {
        file_put_contents($repo.'/src/Catalog.php', $catalog($pins));
        $git('add -A');
        $git('commit -q -m '.escapeshellarg($message));
    };
    $commit($v1, 'one');
    $git('tag v0.1.0');
    $commit(array_replace($v1, ['shell' => 'shell-2']), 'shell fix');
    $git('tag v0.1.1');
    $commit(array_replace($v1, ['core' => 'core-2', 'shell' => 'shell-2', 'notes' => 'notes-2']), 'core and notes fix');
    $script = $repo.'/bin/release-lineages.php';
    releaseLineagesCheck($run($script, []) === [0, 'Features affected: core, notes'], 'with no refs, HEAD is compared with the newest release tag');
    $git('tag v0.1.2');
    releaseLineagesCheck($run($script, []) === [0, 'Features affected: core, notes'], 'a tag on HEAD itself is not its own base');
    releaseLineagesCheck($run($script, ['v0.1.0', 'v0.1.2']) === [0, 'Features affected: core, shell, notes'], 'two named refs span every release between them');
    releaseLineagesCheck($run($script, ['no-such-ref'])[0] === 1, 'an unreadable ref fails');
    // The release whose section already names core (a class change, no pin moved): the command prints nothing to paste, where it printed "none" above it.
    $stdout = function (string $script): array {
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($script).' 2>/dev/null', $output, $code);

        return [$code, implode("\n", $output)];
    };
    file_put_contents($repo.'/CHANGELOG.md', "# Changelog\n\n## Unreleased\n\nFeatures affected: core\n\n### Fixed\n\n- **A core fix.**\n\n## v0.1.2\n\nFeatures affected: core, notes\n");
    $git('add -A');
    $git('commit -q -m core-class-fix');
    releaseLineagesCheck($stdout($script) === [0, ''], 'with the section naming core and no pin moved, nothing is printed to paste above it');
    $commit(array_replace($v1, ['core' => 'core-2', 'shell' => 'shell-3', 'notes' => 'notes-2']), 'shell fix');
    releaseLineagesCheck($run($script, [])[0] === 1, "a pin the section's line leaves out fails the command");
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
} finally {
    exec('rm -rf '.escapeshellarg($repo));
}
