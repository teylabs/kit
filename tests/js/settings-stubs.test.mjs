import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

// The kit's own settings pages follow its build rules (docs/settings-section.md, docs/page-rhythm.md, README "Never a card in a card"): their blocks are
// SettingsSection, FormCard, CollectionCard or ConnectionCard, never hand-drawn. Each pattern below is one the settings audit found in v0.154.3's stubs; each
// stub must be free of all of them.
const features = new URL('../../resources/features/', import.meta.url);
const stubs = [
    'settings/pages/Workspace/Settings/General/Page.vue.stub',
    'settings/pages/Workspace/Settings/Email/Page.vue.stub',
    'settings/pages/Workspace/Settings/Setup/Page.vue.stub',
    'mcp/pages/Workspace/Settings/Connections/Page.vue.stub',
    'workspace-ui/pages/Workspace/Account/Security/Page.vue.stub',
    'workspace-ui/pages/Workspace/Settings/People/Page.vue.stub',
];
const rules = [
    ['a hand-written heading', /<h[1-6][\s>]/],
    ['a hand-drawn card or tile', /class="[^"]*\b(?:rounded-(?:lg|xl)\s[^"]*border|border[^"]*rounded-(?:lg|xl))\b/],
    ['an outer margin on a block', /<(?:section|div|ul|Form)\b[^>]*class="[^"]*\b(?:mt|mb|my)-\d/],
    ['a FormCard footer padded by hand', /px-6 pb-6/],
    ['a bordered list', /<ul[^>]*border-y/],
    ['button classes on a link', /bg-primary px-4|bg-secondary px-4/],
    ['an EmptyState with its padding stripped', /<EmptyState[^>]*class="p-0"[^>]*\/>\s*<\/template>/],
    ['a bare "none" line where a table or list says it is empty', /data-mcp-none/],
    ['a disabled fieldset standing in for LockedForm', /<fieldset :disabled/],
    ['a form field inline in a row', /class="flex flex-wrap items-end gap-2"/],
];
const template = (source) => source.replace(/<script[\s\S]*?<\/script>/g, '');

test('the rules catch each hand-rolled pattern', () => {
    const caught = (snippet) => rules.filter(([, pattern]) => pattern.test(snippet)).map(([name]) => name);
    assert.deepEqual(caught('<h3 class="text-sm">Mail</h3>'), ['a hand-written heading']);
    assert.deepEqual(caught('<section class="bg-card rounded-xl border p-6">'), ['a hand-drawn card or tile']);
    assert.deepEqual(caught('<div class="mt-4 grid">'), ['an outer margin on a block']);
    assert.deepEqual(caught('<SettingsSection title="Mail"><List label="Mail" /></SettingsSection>'), []);
});

for (const stub of stubs) {
    test(`${stub} builds on the section components`, () => {
        const source = template(readFileSync(fileURLToPath(new URL(stub, features)), 'utf8'));
        assert.deepEqual(rules.filter(([, pattern]) => pattern.test(source)).map(([name]) => name), []);
    });
}
