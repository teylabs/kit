import assert from 'node:assert/strict';
import test from 'node:test';
import { copyFileSync, mkdtempSync, readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { flat } from './shape.mjs';

// ActionBar's opt-in `wrap` (a phone header), the menu's icon defaults, the iconless indent, Cancel's destructive row and the dev-only mixed-icons warning.
// Checked by source, comments stripped, and by running actionPlacement and the warning helper: what the components decide, not their markup.
const kit = new URL('../../resources/js/components/Kit/', import.meta.url);
const strip = s => s.replace(/<!--[\s\S]*?-->/g, '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`])\/\/.*$/gm, '$1');
const read = path => flat(strip(readFileSync(new URL(path, kit), 'utf8')));
const bar = read('Action/ActionBar.vue');
const items = read('Action/ActionMenuItems.vue');
const icons = read('Action/actionIcons.ts');
const dir = mkdtempSync(join(tmpdir(), 'kit-wrap-'));
copyFileSync(new URL('Action/actionPlacement.ts', kit), join(dir, 'actionPlacement.ts'));
const { actionIconName } = await import(pathToFileURL(join(dir, 'actionPlacement.ts')).href);
const a = (label, extra = {}) => ({ label, url: `/${label}`, method: 'post', ...extra });

test('wrap is an optional prop defaulting off, in the component and the contract', () => {
    assert.match(bar, /wrap\?: boolean[;}]/);
    assert.match(bar, /wrap: false[,}]/);
    assert.match(read('contract.ts'), /interface ActionBarProps \{[^}]*wrap\?: boolean[;}]/);
});

test('wrap never compacts, renders no compact copy and does not measure; the default path still does', () => {
    assert.match(bar, /const compacted = computed\(\(\) => !props\.wrap && fit\.value\.compact\);/);
    assert.match(bar, /v-if="compacted"/);
    assert.doesNotMatch(bar, /fit\.compact/, 'the template reads the compact state only through compacted');
    assert.match(bar, /if \(props\.wrap\) \{measured\.value = null; return\}/);
    assert.match(bar, /if \(typeof ResizeObserver === 'undefined' \|\| !root\.value\) return;/, 'the default path keeps its observer');
});

test('wrap without declared groups gives each action its own part, no menu; only the first is the lead', () => {
    assert.match(bar, /props\.wrap \? shown\.value\.map\(\(action, index\) => \(\{key: `wrap-\$\{index\}`, inline: \[action\], menu: \[\] as ActionDescriptor\[\]\}\)\) : \[\{key: 'actions', \.\.\.placeActions\(shown\.value\)\}\]/);
    assert.match(bar, /const at = \(key: string, index: number\) => key\.startsWith\('wrap-'\) \? Number\(key\.slice\(5\)\) : index;/);
});

test('menu icon defaults by key and by label; an explicit icon always wins; inline rows keep only plus', () => {
    const cases = [
        ['Reopen order', 'reopen', 'lock-open'], ['Re-open order', 're-open', 'lock-open'],
        ['Cancel booking', 'cancel', 'x'], ['Decline invite', 'decline', 'x'], ['Merge records', 'merge', 'merge'],
        ['Delete note', 'delete', 'trash'], ['Remove member', 'remove', 'trash'], ['Download PDF', 'download', 'download'],
        ['Edit details', 'edit', 'pencil'],
        ['Revoke access', 'revoke', 'ban'], ['Void invoice', 'void', 'ban'], ['Disconnect', 'disconnect', 'unplug'],
        ['Connect Square', 'connect', 'plug'], ['Reconnect with Square', 'reconnect', 'refresh-cw'], ['Replace card reader', 'replace', 'replace'],
        ['Unlink account', 'unlink', 'unlink'], ['Link account', 'link', 'link'], ['Approve request', 'approve', 'check'],
        ['Make active', 'make-active', 'check'], ['Resume sync', 'resume', 'play'], ['Pause sync', 'pause', 'pause'],
        ['Archive project', 'archive', 'archive'], ['Restore project', 'restore', 'archive-restore'], ['Send invoice', 'send', 'send'],
        ['Publish page', 'publish', 'send'], ['Pair device', 'pair', 'link-2'], ['Check connection', 'check', 'circle-check'],
        ['Test webhook', 'test', 'flask-conical'], ['Suspend', 'suspend', 'pause'], ['Reinstate', 'reinstate', 'play'],
        ['Make owner', 'make-owner', 'crown'], ['Transfer ownership', 'transfer-ownership', 'crown'],
    ];
    for (const [label, key, icon] of cases) {
        assert.equal(actionIconName(a(label, { key }), true), icon, `${key} by key`);
        assert.equal(actionIconName(a(label), true), icon, `${label} by label`);
        assert.equal(actionIconName(a('Something', { key }), true), icon, `${key} by key alone`);
        assert.equal(actionIconName(a(label, { key, icon: 'mail' }), true), 'mail', `${key}: an explicit icon wins`);
        assert.equal(actionIconName(a(label, { key })), null, `${key}: no default inline`);
    }
    assert.equal(actionIconName(a('Rename', { key: 'rename' }), true), null, 'an unknown intent stays iconless');
    assert.equal(actionIconName(a('Cancellation policy'), true), null, 'a whole word only');
});

test('a label matches on its first word only: a longer verb is never read as the shorter one inside it', () => {
    const cases = [
        ['Reconnect with Square', 'refresh-cw'], ['Disconnect Square', 'unplug'], ['Disconnect', 'unplug'], ['Connect with Square', 'plug'],
        ['Unlink', 'unlink'], ['Unpair device', null], ['Connection settings', null], ['Linked accounts', null], ['Testimonials', null],
        ['Checkout', null], ['Check in guest', null], ['Check-out', null], ['Paused items', null], ['Restored copy', null],
        ['Re-send invoice', null], ['Resend invoice', null], ['Sender name', null], ['Make active copy', 'check'], ['Make a copy', null],
        ['reconnect', 'refresh-cw'], ['Add connection', 'plus'],
        ['Make owner', 'crown'], ['Make active', 'check'], ['Make owners', null], ['Make ownership report', null], ['Make admin', null],
        ['Suspend member', 'pause'], ['Suspended members', null], ['Reinstate member', 'play'], ['Reinstated', null], ['Transfer funds', null],
    ];
    for (const [label, icon] of cases) assert.equal(actionIconName(a(label), true), icon, label);
    // The split-button menu an app showed mixing rows: every row now has an icon, and Disconnect's is not Connect's.
    const menu = ['Reconnect with Square', 'Replace', 'Add connection', 'Disconnect'].map(label => actionIconName(a(label), true));
    assert.deepEqual(menu, ['refresh-cw', 'replace', 'plus', 'unplug']);
    assert.equal(actionIconName(a('Disconnect', { key: 'connect' }), true), 'plug', 'a key still wins over the label');
    // Settings › People's member menu, as Concierge keys it and PeopleTable labels it: Make owner is a crown, never Make active's check.
    const people = [['Change role', 'change-role'], ['Suspend', 'suspend'], ['Make owner', 'transfer-ownership'], ['Remove', 'remove']].map(([label, key]) => actionIconName(a(label, { key }), true));
    assert.deepEqual(people.slice(1), ['pause', 'crown', 'trash']);
});

test('every default names a known icon', () => {
    const defaults = [["'lock-open'", 'LockOpen'], ['x', 'X'], ['merge', 'Merge'], ['download', 'Download'], ['trash', 'Trash'], ['pencil', 'Pencil'],
        ['ban', 'Ban'], ['unplug', 'Unplug'], ['plug', 'Plug'], ["'refresh-cw'", 'RefreshCw'], ['replace', 'Replace'], ['unlink', 'Unlink'], ['link', 'Link'],
        ['check', 'Check'], ['play', 'Play'], ['pause', 'Pause'], ['archive', 'Archive'], ["'archive-restore'", 'ArchiveRestore'], ['send', 'Send'],
        ["'link-2'", 'Link2'], ["'circle-check'", 'CircleCheck'], ["'flask-conical'", 'FlaskConical'], ["'credit-card'", 'CreditCard'],
        ['crown', 'Crown'], ["'user-cog'", 'UserCog']];
    for (const [name, component] of defaults) {
        assert.match(icons, new RegExp(`[{ ]${name}: ${component}[,}]`));
        assert.match(icons, new RegExp(`import \\{[^}]*\\b${component},`));
    }
});

test('the More menu: a destructive row is red, and a row without an icon keeps an icon-sized spacer when another row has one', () => {
    assert.equal((items.match(/action\.destructive && 'text-destructive-text focus:text-destructive-text'/g) ?? []).length, 2);
    assert.match(items, /const anyIcon = computed\(\(\) => props\.iconSpacer \|\| props\.actions\.some\(action => menuIcon\(action\)\)\);/);
    // One spacer after each of the six row kinds' icon.
    assert.equal((items.match(/<span v-else-if="anyIcon" class="inline-block size-4 shrink-0" aria-hidden="true" data-menu-icon-spacer \/>/g) ?? []).length, 6);
});

test('mixed-icons warning: dev builds only, once per menu, only when a menu mixes', async () => {
    const source = readFileSync(new URL('Action/actionIcons.ts', kit), 'utf8');
    const body = source.slice(source.indexOf('export function mixedIconsWarning'));
    const load = async (dev) => {
        const file = join(dir, `warning-${dev}.ts`);
        const { writeFileSync } = await import('node:fs');
        writeFileSync(file, body.replace(/import\.meta\.env\?\.DEV/g, String(dev)));
        return (await import(pathToFileURL(file).href)).mixedIconsWarning;
    };
    const original = console.warn;
    const seen = [];
    console.warn = (message) => seen.push(message);
    try {
        const dev = (await load(true))('ActionBar menu');
        dev([true, true]);
        dev([false, false]);
        assert.equal(seen.length, 0, 'all or none: no warning');
        dev([true, false]);
        dev([false, true]);
        assert.equal(seen.length, 1, 'warns once per menu');
        assert.match(seen[0], /ActionBar menu/);
        (await load(true))('ButtonGroup menu')([true, false]);
        assert.equal(seen.length, 2, 'another menu warns for itself');
        (await load(false))('ActionBar menu')([true, false]);
        assert.equal(seen.length, 2, 'production never warns');
    } finally {
        console.warn = original;
    }
    assert.match(items, /const warnMixed = mixedIconsWarning\('ActionBar menu'\);/);
    const group = read('Action/ButtonGroup.vue');
    assert.match(group, /const warnMixed = mixedIconsWarning\('ButtonGroup menu'\);/);
    assert.match(group, /if \(!import\.meta\.env\?\.DEV \|\| !\(el instanceof HTMLElement\)\) return;/);
    assert.match(group, /<div :ref="checkIcons" class="py-1"><slot name="menu" \/><\/div>/);
});

test('DropdownAction: a known icon name or the verb map draws the lucide icon; any other icon stays the older CSS class; a destructive row is red', () => {
    const dropdown = read('Menu/DropdownAction.vue');
    assert.match(dropdown, /if \(own && !actionIcons\[own\]\) return undefined; return actionIcons\[actionIconName\(normal\.value, true\) \?\? ''\]\}\);/);
    assert.match(dropdown, /const legacyIcon = computed\(\(\) => !icon\.value && normal\.value\?\.icon \? normal\.value\.icon : null,?\);/);
    // Every row kind (blocked, confirm, download, new tab, Inertia) draws the same icon slot, and no other.
    assert.equal((dropdown.match(/<component :is="icon" v-if="icon" class="size-4" :class="iconClass" aria-hidden="true" data-action-icon \/><i v-else-if="legacyIcon" aria-hidden="true" :class="\[legacyIcon, iconClass\]" \/>/g) ?? []).length, 5);
    assert.doesNotMatch(dropdown, /:class="\[normal\.icon/);
    assert.equal((dropdown.match(/:destructive="normal\.danger"/g) ?? []).length, 4, 'each DropdownItem row is red when destructive (DropdownConfirm tones its own)');
    assert.match(read('Action/singleAction.ts'), /key: kit\.key \?\? null,/, 'the key reaches the verb map');
});
