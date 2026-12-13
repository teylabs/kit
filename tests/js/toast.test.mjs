import assert from 'node:assert/strict';
import test from 'node:test';
import { copyFileSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

const kit = new URL('../../resources/js/components/Kit/', import.meta.url);
const dir = mkdtempSync(join(tmpdir(), 'kit-toast-'));
copyFileSync(new URL('Feedback/toastPlacement.ts', kit), join(dir, 'toastPlacement.ts'));
const { resolvePosition, toastPosition, toastOffsets, toastPlacement, topClearance, controlsClearance, flashedToast, resolveTrigger, toastPlan, toastTiming, isAway, whenBack, toastGate, fromInertiaUI, toInertiaUI, toastPoliteness } = await import(pathToFileURL(join(dir, 'toastPlacement.ts')).href);

const shell = (over = {}) => ({ bars: { count: 0, height: 0 }, small: false, headerActions: false, ...over });
const bar = { count: 1, height: 56 };

test('auto is top-center, on desktop and on phones, with or without sticky bars', () => {
    for (const state of [{}, { headerActions: true }, { bars: bar }, { small: true }, { small: true, bars: bar }]) assert.equal(resolvePosition('auto', shell(state)), 'top-center', JSON.stringify(state));
    assert.equal(resolvePosition(undefined, shell()), 'top-center', 'no position shared');
    assert.equal(resolvePosition('top-left', shell()), 'top-center', 'an unknown position is auto');
    assert.deepEqual(toastPlacement('auto', shell({ bars: bar })), { position: 'top-center', offset: 16 }, 'bottom bars never move a top toast');
});
test('an app\'s own position is kept on desktop; on phones it keeps its edge and centres', () => {
    for (const position of ['top-center', 'top-right', 'bottom-right', 'bottom-center']) assert.equal(resolvePosition(position, shell({ bars: bar, headerActions: true })), position);
    for (const [position, phone] of [['top-center', 'top-center'], ['top-right', 'top-center'], ['bottom-right', 'bottom-center'], ['bottom-center', 'bottom-center']]) assert.equal(resolvePosition(position, shell({ small: true })), phone, position);
});
test('every top position sits below the registered top bars; every bottom one above the registered bottom bars', () => {
    const both = { count: 1, height: 56, top: 48 };
    for (const position of ['top-center', 'top-right']) {
        assert.deepEqual(toastPlacement(position, shell({ bars: both })), { position, offset: 16 + 48 }, position);
        assert.deepEqual(toastPlacement(position, shell()), { position, offset: 16 }, `${position} without bars`);
    }
    for (const position of ['bottom-right', 'bottom-center']) assert.deepEqual(toastPlacement(position, shell({ bars: both })), { position, offset: 16 + 56 + 8 }, position);
    assert.deepEqual(toastPlacement('bottom-right', shell({ small: true, bars: both })), { position: 'bottom-center', offset: 16 + 56 + 8 }, 'a phone\'s bottom stack');
});
test('a toast\'s own position wins over the app\'s; on phones it centres on its edge; an unknown one is the app\'s', () => {
    assert.equal(toastPosition('bottom-right', 'top-center', shell()), 'bottom-right');
    assert.equal(toastPosition(undefined, 'top-right', shell()), 'top-right');
    assert.equal(toastPosition('top-left', 'top-right', shell()), 'top-right');
    assert.equal(toastPosition(undefined, 'auto', shell()), 'top-center');
    assert.equal(toastPosition('top-right', 'auto', shell({ small: true })), 'top-center');
    assert.equal(toastPosition('bottom-right', 'auto', shell({ small: true })), 'bottom-center');
});
test('offsets: the bottom edge clears the taller of the sticky bars and a modal footer at the foot', () => {
    assert.deepEqual(toastOffsets(shell()), { top: 16, bottom: 16 });
    assert.deepEqual(toastOffsets(shell({ bars: bar })), { top: 16, bottom: 16 + 56 + 8 });
    assert.deepEqual(toastOffsets(shell({ bars: bar }), 72), { top: 16, bottom: 16 + 72 + 8 });
    assert.deepEqual(toastOffsets(shell(), 40), { top: 16, bottom: 16 + 40 + 8 });
});
test('top toasts clear only the bars pinned at the screen\'s top and the registered top bars, never the title row, a card header or a hero', () => {
    assert.equal(topClearance([], 900), 0);
    assert.equal(topClearance([{ top: 0, bottom: 64 }], 900), 64, 'a public header bar');
    assert.equal(topClearance([{ top: 0, bottom: 64 }, { top: 96, bottom: 136 }], 900), 64, 'the title row under the bar is not a bar');
    assert.equal(topClearance([{ top: -40, bottom: 24 }], 900), 0, 'a card header scrolled half off the top is not a bar');
    assert.equal(topClearance([{ top: 0, bottom: 64 }, { top: 0, bottom: 600 }], 900), 64, 'a box reaching past the top third is ignored');
    assert.equal(topClearance([{ top: 400, bottom: 440 }], 900), 0, 'a header lower down is ignored');
    assert.equal(topClearance([{ top: 0, bottom: 106 }], 900, 154), 154, 'a registered top bar under the shell');
    assert.equal(topClearance([{ top: 0, bottom: 106 }], 900, 0), 106, 'no registered top bar');
});
test('top toasts clear a header\'s control row while it shows near the top, and only then', () => {
    const row = (top, bottom, left = 900, right = 1150) => ({ top, bottom, left, right });
    assert.equal(controlsClearance([], 65, 800), 65, 'no controls: under the bars');
    assert.equal(controlsClearance([row(120, 156)], 65, 800), 156, 'a Page header\'s actions under the trail: below them');
    // A 667px phone: the top third ends at 222. Two notices (100px) push the actions to 268, so they count only with the notices' height given.
    assert.equal(controlsClearance([row(268, 304)], 171, 667), 171, 'past the top third, the actions do not count');
    assert.equal(controlsClearance([row(268, 304)], 171, 667, 100), 304, 'below 100px of notices, the top third starts 100px lower and they do');
    assert.equal(controlsClearance([row(420, 456)], 171, 667, 100), 171, 'a row lower still stays out');
    assert.equal(controlsClearance([row(120, 156), row(150, 190, 0, 390)], 65, 800), 190, 'the lowest row (a phone\'s wrapped actions)');
    assert.equal(controlsClearance([row(20, 56)], 113, 800), 113, 'scrolled under a stuck top bar: the bar');
    assert.equal(controlsClearance([row(90, 126)], 113, 800), 126, 'half under the bar, still showing: below it');
    assert.equal(controlsClearance([row(300, 336)], 65, 800), 65, 'lower than the top third: not a header');
    assert.equal(controlsClearance([row(120, 120, 0, 0)], 65, 800), 65, 'not drawn (an empty or hidden row)');
});
test('top toasts clear the lowest control row stacked in a run that starts in the top third', () => {
    const row = (top, bottom) => ({ top, bottom, left: 0, right: 390 });
    // A phone's Page header actions (162 to 198), then the Workbench's PaneTabs 33px lower: one run, cleared below the tabs.
    assert.equal(controlsClearance([row(231, 267), row(162, 198)], 65, 844), 267, 'PaneTabs under the header\'s actions, in either order');
    // Module tabs, a wrapped title, then the actions and PaneTabs starting past the top third (281): the actions start the run, the tabs join it.
    assert.equal(controlsClearance([row(122, 158), row(222, 258), row(291, 327)], 65, 844), 327, 'a stacked row past the top third joins its run');
    assert.equal(controlsClearance([row(222, 258), row(299, 335)], 65, 844), 258, 'more than 40px lower: not stacked');
    assert.equal(controlsClearance([row(290, 326), row(330, 366)], 65, 844), 65, 'a run that starts past the top third: none');
    assert.equal(controlsClearance([row(20, 56), row(80, 116)], 113, 844), 116, 'a row under the bars starts no run; the one showing below them does');
});
test('a flashed position is kept when known and dropped when not', () => {
    assert.equal(flashedToast({ type: 'success', message: 'Saved', position: 'bottom-right' }).position, 'bottom-right');
    assert.equal('position' in flashedToast({ type: 'success', message: 'Saved', position: 'middle' }), false);
});
test('the toaster renders only what the server flashed', () => {
    assert.equal(flashedToast(null), null);
    assert.equal(flashedToast({ type: 'danger', message: 'x' }), null);
    assert.equal(flashedToast({ type: 'success', message: '' }), null);
    assert.equal(flashedToast({ type: 'success', message: 'Saved' }).message, 'Saved');
});

const el = (key, box = { top: 100, left: 100, bottom: 136, right: 200, width: 100, height: 36 }, isConnected = true) => ({ isConnected, getAttribute: (n) => (n === 'data-action' ? key : null), getBoundingClientRect: () => box });
const viewport = { width: 1280, height: 800 };

test('resolve: the only element with the key, or the last activated one among many', () => {
    const save = el('save');
    assert.equal(resolveTrigger('save', [el('cancel'), save], null, viewport), save);
    const rowA = el('change-role');
    const rowB = el('change-role');
    assert.equal(resolveTrigger('change-role', [rowA, rowB], rowB, viewport), rowB);
    assert.equal(resolveTrigger('change-role', [rowA, rowB], null, viewport), null, 'ambiguous with no activation: no trigger');
});
test('fallback: no from, a missing, removed or offscreen element is no trigger, and a plain toast', () => {
    assert.equal(resolveTrigger(undefined, [el('save')], null, viewport), null);
    assert.equal(resolveTrigger('save', [], null, viewport), null);
    const gone = el('save', undefined, false);
    assert.equal(resolveTrigger('save', [gone], gone, viewport), null);
    assert.equal(resolveTrigger('save', [el('save', { top: 900, left: 10, bottom: 930, right: 60, width: 50, height: 30 })], null, viewport), null);
    for (const style of ['fly-out', 'anchored', 'pulse', 'plain']) assert.deepEqual(toastPlan(style, false, false), { shell: true, flight: false, anchored: false, pulse: false, animate: true });
});
test('styles with a trigger', () => {
    assert.deepEqual(toastPlan('fly-out', true, false), { shell: true, flight: true, anchored: false, pulse: false, animate: true });
    assert.deepEqual(toastPlan('anchored', true, false), { shell: false, flight: false, anchored: true, pulse: false, animate: true });
    assert.deepEqual(toastPlan('pulse', true, false), { shell: true, flight: false, anchored: false, pulse: true, animate: true });
});
test('reduced motion: no flight (a toast and a pulse); anchored stays, unanimated', () => {
    assert.deepEqual(toastPlan('fly-out', true, true), { shell: true, flight: false, anchored: false, pulse: true, animate: false });
    assert.deepEqual(toastPlan('anchored', true, true), { shell: false, flight: false, anchored: true, pulse: false, animate: false });
});

test('durations: timed as sent, null persistent, a missing duration the default', () => {
    assert.deepEqual(toastTiming(4000, false), { duration: 4000, deferred: null });
    assert.deepEqual(toastTiming(null, false), { duration: Infinity, deferred: null });
    assert.deepEqual(toastTiming(null, true), { duration: Infinity, deferred: null }, 'a persistent toast is unaffected by the away rule');
    assert.deepEqual(toastTiming(undefined, false), { duration: 4000, deferred: null });
});
test('away: hidden at show is paused, and the duration starts only when visible and focused again', () => {
    const doc = Object.assign(new EventTarget(), { hidden: true, focused: false, hasFocus() { return this.focused; } });
    const win = new EventTarget();
    assert.equal(isAway(doc), true);
    assert.deepEqual(toastTiming(8000, isAway(doc)), { duration: Infinity, deferred: 8000 });
    let started = 0;
    whenBack(doc, win, () => started++);
    doc.hidden = false;
    doc.dispatchEvent(new Event('visibilitychange'));
    assert.equal(started, 0, 'visible but unfocused is still away');
    doc.focused = true;
    win.dispatchEvent(new Event('focus'));
    assert.equal(started, 1, 'focus starts it');
    win.dispatchEvent(new Event('focus'));
    doc.dispatchEvent(new Event('visibilitychange'));
    assert.equal(started, 1, 'once');
});
test('away: unfocused at show waits for focus; cancelling stops it', () => {
    const doc = Object.assign(new EventTarget(), { hidden: false, focused: false, hasFocus() { return this.focused; } });
    const win = new EventTarget();
    let started = 0;
    const cancel = whenBack(doc, win, () => started++);
    cancel();
    doc.focused = true;
    win.dispatchEvent(new Event('focus'));
    assert.equal(started, 0);
    assert.equal(isAway(doc), false);
    assert.deepEqual(toastTiming(4000, isAway(doc)), { duration: 4000, deferred: null }, 'present at show: timed at once');
});
test('dedupe: the same id twice shows once; two ids with the same content show twice', () => {
    const fresh = toastGate();
    const saved = (id) => ({ id, type: 'success', message: 'Saved', style: 'pulse', duration: 4000 });
    assert.equal(fresh(saved('01A')), true);
    assert.equal(fresh(saved('01A')), false, 'an equal copy with the same id is not shown again');
    assert.equal(fresh(saved('01B')), true, 'a second identical save is a second toast');
    assert.equal(fresh(undefined), false);
});
test('dedupe: a full page load (onMounted, then the first flash event) shows once', () => {
    const fresh = toastGate();
    const onPage = { id: '01C', type: 'info', message: 'Connected' };
    const fromEvent = JSON.parse(JSON.stringify(onPage));
    assert.notEqual(onPage, fromEvent);
    assert.deepEqual([fresh(onPage), fresh(fromEvent)], [true, false]);
});
test('dedupe: a toast without an id falls back to identity', () => {
    const fresh = toastGate();
    const old = { type: 'success', message: 'Saved' };
    assert.deepEqual([fresh(old), fresh(old), fresh({ ...old })], [true, false, true]);
});
test('dedupe: only a few recent ids are kept', () => {
    const fresh = toastGate(2);
    ['1', '2', '3'].forEach((id) => fresh({ id, type: 'info', message: 'x' }));
    assert.equal(fresh({ id: '3', type: 'info', message: 'x' }), false);
    assert.equal(fresh({ id: '1', type: 'info', message: 'x' }), true, 'the oldest id has been forgotten');
});

// The inertiaui shim (kit.toasts.driver inertiaui): the package's list carries kit toasts as InertiaUIToasts::payload makes them.
test('inertiaui: a kit toast in the package\'s list reads back as the kit\'s toast, trigger and style included', () => {
    const payload = { uuid: '01K', id: '01K', type: 'success', title: 'Saved', actions: [{ label: 'Undo', href: '/undo', method: 'post' }], duration: 8000, data: { kit: { from: 'save', style: 'fly-out' } } };
    assert.deepEqual(fromInertiaUI(payload), { id: '01K', type: 'success', message: 'Saved', action: { label: 'Undo', href: '/undo', method: 'post' }, from: 'save', style: 'fly-out', duration: 8000 });
    assert.deepEqual(fromInertiaUI({ ...payload, actions: [{ label: 'Open', href: '/x' }], duration: null }).action, { label: 'Open', href: '/x', method: 'get' }, 'a GET action has no method in the package\'s shape');
    assert.equal(fromInertiaUI({ ...payload, duration: null }).duration, null, 'null stays until dismissed');
});
test('inertiaui: a toast the package made itself, or one the kit cannot render, is left alone', () => {
    assert.equal(fromInertiaUI({ uuid: 'a', type: 'success', title: 'Quota' }), null, 'no data.kit: the package\'s own');
    assert.equal(fromInertiaUI({ uuid: 'a', type: 'loading', title: 'Working', data: { kit: {} } }), null, 'a type the kit does not have');
    assert.equal(fromInertiaUI({ type: 'success', title: 'x', data: { kit: {} } }), null, 'no uuid');
});
test('inertiaui: a kit:toast:show toast becomes the package\'s toast() call with its id and duration', () => {
    assert.deepEqual(toInertiaUI({ id: 't1', type: 'warning', message: 'Order kept', description: 'Refused', duration: null }), { title: 'Order kept', options: { id: 't1', type: 'warning', description: 'Refused', duration: null, politeness: 'assertive' } });
    assert.deepEqual(toInertiaUI({ id: 't2', type: 'info', message: 'x', action: { label: 'Open', href: '/a' }, duration: 4000 }).options.actions, [{ label: 'Open', href: '/a', method: 'get' }]);
});

// kit.toasts.driver inertiaui before the app bridges: no throw, null (the shell renders with Sonner), one console warning, then the bridged parts, with the <Form> defaults applied.
test('inertiaUIToasts falls back unbridged, warning once', async () => {
    // applyFormDefaults reads Inertia's <Form>, which node cannot load here: a stand-in counts the calls.
    writeFileSync(join(dir, 'formDefaults.ts'), 'export let calls = 0;\nexport function applyFormDefaults(): boolean {\n    calls++;\n    return true;\n}\n');
    writeFileSync(join(dir, 'inertiaui.ts'), readFileSync(new URL('Feedback/inertiaui.ts', kit), 'utf8').replace("from '../Form/formDefaults'", "from './formDefaults.ts'"));
    const { inertiaUIToasts, bridgeInertiaUIToasts } = await import(pathToFileURL(join(dir, 'inertiaui.ts')).href);
    const formDefaults = await import(pathToFileURL(join(dir, 'formDefaults.ts')).href);
    const warn = console.warn;
    const warnings = [];
    console.warn = (message) => warnings.push(message);
    try {
        assert.equal(inertiaUIToasts(), null);
        assert.equal(inertiaUIToasts(), null);
    } finally {
        console.warn = warn;
    }
    assert.equal(warnings.length, 1);
    assert.match(warnings[0], /bridgeInertiaUIToasts/);
    const parts = { Toaster: {}, toast: Object.assign(() => 'id', { dismiss() {} }) };
    assert.equal(formDefaults.calls, 0);
    bridgeInertiaUIToasts(parts);
    assert.equal(inertiaUIToasts(), parts);
    assert.equal(formDefaults.calls, 1, 'bridging also applies the kit\'s <Form> defaults, so saved forms stop being dirty without a line of their own in app.ts');
});

test('politeness: by type unless the server says, and it survives the inertiaui round trip', () => {
    assert.equal(toastPoliteness({ type: 'success', message: 'Saved' }), 'polite');
    assert.equal(toastPoliteness({ type: 'info', message: 'Note' }), 'polite');
    assert.equal(toastPoliteness({ type: 'warning', message: 'Careful' }), 'assertive');
    assert.equal(toastPoliteness({ type: 'error', message: 'Failed' }), 'assertive');
    assert.equal(toastPoliteness({ type: 'success', message: 'Paid', politeness: 'assertive' }), 'assertive');
    assert.equal(toastPoliteness({ type: 'error', message: 'Retrying', politeness: 'polite' }), 'polite');
    assert.equal(toastPoliteness({ type: 'error', message: 'x', politeness: 'off' }), 'assertive', 'an unknown value falls back to the type');
    const back = fromInertiaUI({ uuid: '01K', id: '01K', type: 'success', title: 'Paid', duration: 8000, data: { kit: { style: 'plain', politeness: 'assertive' } } });
    assert.equal(toastPoliteness(back), 'assertive');
    assert.equal(toInertiaUI({ id: 't3', type: 'error', message: 'Retrying', politeness: 'polite' }).options.politeness, 'polite', 'the package announces at the kit\'s level');
});
