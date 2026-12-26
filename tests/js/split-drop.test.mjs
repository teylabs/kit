import assert from 'node:assert/strict';
import test from 'node:test';
import { copyFileSync, mkdirSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

// The stubs are TypeScript with a .stub suffix; node strips types from a plain .ts copy.
const dir = mkdtempSync(join(tmpdir(), 'kit-split-drop-'));
// A stand-in for Inertia's client whose requests fail, so the default sender's fallback runs without the package installed.
const inertia = join(dir, 'node_modules', '@inertiajs', 'vue3');
mkdirSync(inertia, { recursive: true });
writeFileSync(join(inertia, 'package.json'), JSON.stringify({ name: '@inertiajs/vue3', type: 'module', main: 'index.js' }));
writeFileSync(join(inertia, 'index.js'), "export const http = { getClient: () => ({ request: () => Promise.reject(new Error('offline')) }) };\n");
const load = async path => {
    const name = path.split('/').pop();
    copyFileSync(new URL(`../../resources/js/components/Kit/${path}.ts`, import.meta.url), join(dir, `${name}.ts`));
    return import(pathToFileURL(join(dir, `${name}.ts`)).href);
};
const { splitStorage, splitFallbackKey } = await load('Layout/splitState');
const { checkSelection, capturePaste, describeProblem, sizeHint } = await load('Form/captureFiles');

const memory = (seed = {}) => { const items = { ...seed }; return { items, getItem: key => items[key] ?? null, setItem: (key, value) => { items[key] = String(value); } }; };
const flush = () => new Promise(resolve => setTimeout(resolve, 0));
const key = splitFallbackKey('person-1', 'builder');

test('server state wins over the local fallback, which is read only without it', () => {
    const local = memory({ [key]: 'local' });
    assert.equal(splitStorage({ key: 'builder', scope: 'person-1', state: 'server', local: () => local }).getItem('x'), 'server');
    assert.equal(splitStorage({ key: 'builder', scope: 'person-1', local: () => local }).getItem('x'), 'local');
    assert.equal(key, 'kit:split:person-1:builder');
});

test('a changed value goes to the preference as { key, value }; unchanged values send nothing', async () => {
    const sent = [];
    const saved = [];
    const local = memory();
    const storage = splitStorage({ key: 'builder', scope: 'person-1', state: 'a', preference: { url: '/prefs', method: 'post' }, send: async (preference, body) => { sent.push([preference.url, body]); return true; }, local: () => local, saved: value => saved.push(value) });
    storage.setItem('x', 'a');
    storage.setItem('x', 'b');
    await flush();
    assert.deepEqual(sent, [['/prefs', { key: 'builder', value: 'b' }]]);
    assert.deepEqual(saved, ['b']);
    assert.deepEqual(local.items, {});
    assert.equal(storage.getItem('x'), 'b');
});

test('no descriptor, a rejected write or a network failure fall back to localStorage', async () => {
    for (const send of [undefined, async () => false, async () => { throw new Error('offline'); }]) {
        const local = memory();
        splitStorage({ key: 'builder', scope: 'person-1', preference: send ? { url: '/prefs', method: 'post' } : null, send, local: () => local }).setItem('x', 'v');
        await flush();
        assert.deepEqual(local.items, { [key]: 'v' });
    }
});

test('blocked storage never throws', () => {
    const blocked = () => { throw new Error('SecurityError'); };
    const storage = splitStorage({ key: 'builder', scope: 'person-1', local: () => ({ getItem: blocked, setItem: blocked }) });
    assert.equal(storage.getItem('x'), null);
    assert.doesNotThrow(() => storage.setItem('x', 'v'));
});

test('accept reads like the picker: .ext by the file name, type/* as a prefix, a MIME type exactly, ignoring case; an empty list takes anything', () => {
    const limits = (accept) => ({ accept, maxBytes: 1_000, maxFiles: 9 });
    const notes = { name: 'Notes.MD', type: '', size: 10 };
    const csv = { name: 'rates.csv', type: 'application/vnd.ms-excel', size: 10 };
    const png = { name: 'shot.png', type: 'image/png', size: 10 };
    assert.equal(checkSelection([notes], limits(['.md', '.txt'])), null, 'a .md with an empty type, by its extension');
    assert.equal(checkSelection([csv], limits(['.csv'])), null, 'a .csv whatever type the browser reports');
    assert.equal(checkSelection([png], limits(['image/*'])), null, 'image/* takes image/png');
    assert.equal(checkSelection([png], limits(['IMAGE/PNG'])), null);
    assert.equal(checkSelection([notes, csv, png], limits([])), null, 'no accept takes any file, as the native input does');
    assert.deepEqual(checkSelection([csv], limits(['image/*', '.md'])), { kind: 'type', name: 'rates.csv' });
    assert.deepEqual(checkSelection([{ name: 'shot.png.exe', type: 'application/x-msdownload', size: 1 }], limits(['.png'])), { kind: 'type', name: 'shot.png.exe' }, 'the extension is the end of the name');
    assert.deepEqual(checkSelection([{ name: 'imagery.txt', type: 'imagery/x', size: 1 }], limits(['image/*'])), { kind: 'type', name: 'imagery.txt' }, 'image/* is the image/ prefix, not image');
    assert.deepEqual(checkSelection([{ name: 'md', type: '', size: 1 }], limits(['.md'])), { kind: 'type', name: 'md' }, 'a bare name is no extension');
});

test('a paste keeps the files accept takes, by extension and wildcard too, and leaves a text paste alone', () => {
    const paste = (files) => { let prevented = false; return { event: { clipboardData: { files }, preventDefault: () => { prevented = true; } }, prevented: () => prevented }; };
    const md = { name: 'brief.md', type: '' };
    const jpg = { name: 'a.jpg', type: 'image/jpeg' };
    const exe = { name: 'x.exe', type: 'application/x-msdownload' };
    const mixed = paste([md, jpg, exe]);
    assert.deepEqual(capturePaste(mixed.event, ['.md', 'image/*']), [md, jpg]);
    assert.equal(mixed.prevented(), true);
    const text = paste([]);
    assert.deepEqual(capturePaste(text.event, ['.md']), []);
    assert.equal(text.prevented(), false, 'a text paste reaches the page');
});

test('a selection fits only by type, size and count (one file by default); otherwise the first problem is named', () => {
    const limits = { accept: ['application/pdf', 'image/jpeg'], maxBytes: 100_000_000 };
    const pdf = { name: 'a.pdf', type: 'application/pdf', size: 100 };
    assert.equal(checkSelection([pdf], limits), null);
    assert.equal(checkSelection([], limits), null);
    assert.equal(checkSelection([pdf, pdf], { ...limits, maxFiles: 2 }), null);
    assert.deepEqual(checkSelection([pdf, pdf], limits), { kind: 'count' });
    assert.deepEqual(checkSelection([{ ...pdf, name: 'plan.pdf', size: 100_000_001 }], limits), { kind: 'size', name: 'plan.pdf' });
    assert.deepEqual(checkSelection([pdf, { name: 'setup.exe', type: 'application/x-msdownload', size: 1 }], { ...limits, maxFiles: 5 }), { kind: 'type', name: 'setup.exe' });
    assert.deepEqual(checkSelection([{ name: 'big.exe', type: 'x/y', size: 999_999_999 }], limits), { kind: 'type', name: 'big.exe' });
});

test('each problem reads as one sentence naming the file and the reason', () => {
    const limits = { accept: ['application/pdf'], maxBytes: 100_000_000, maxFiles: 100 };
    assert.equal(describeProblem({ kind: 'type', name: 'setup.exe' }, limits), "setup.exe isn't an accepted type");
    assert.equal(describeProblem({ kind: 'size', name: 'plan.pdf' }, limits), 'plan.pdf is over 95.3 MB');
    assert.equal(describeProblem({ kind: 'size', name: 'a.pdf' }, { ...limits, maxBytes: 1536 * 1024 }), 'a.pdf is over 1.5 MB');
    assert.equal(describeProblem({ kind: 'count' }, limits), 'Only 100 files at once');
    assert.equal(describeProblem({ kind: 'count' }, { ...limits, maxFiles: undefined }), 'Only 1 file at once');
});

test('the fallback hint states the per-file limit in plain MB (of 1024² bytes), to one decimal place where needed, rounded down', () => {
    assert.equal(sizeHint(10240 * 1024), 'Up to 10 MB each');
    assert.equal(sizeHint(1536 * 1024), 'Up to 1.5 MB each');
    assert.equal(sizeHint(100_000_000), 'Up to 95.3 MB each');
});

test('the default sender goes through Inertia\'s HTTP client and falls back to local storage when it cannot send', async () => {
    const source = (await import('node:fs')).readFileSync(new URL('../../resources/js/components/Kit/Layout/splitState.ts', import.meta.url), 'utf8');
    assert.match(source, /^import \{ http \} from '@inertiajs\/vue3';$/m);
    assert.doesNotMatch(source, /import\('@inertiajs\/vue3'\)/);
    assert.doesNotMatch(source, /fetch\(|document\.cookie/);
    const local = memory();
    const storage = splitStorage({ key: 'builder', scope: 'person-1', preference: { url: '/prefs', method: 'post' }, local: () => local });
    storage.setItem('x', 'c');
    await new Promise(resolve => setTimeout(resolve, 50));
    assert.deepEqual(local.items, { [key]: 'c' });
});
