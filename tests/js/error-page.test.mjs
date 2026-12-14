import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

// The Error page is an EmptyState: its message, then a real Button for the recovery (a guest's: Sign in and the home page), grouped in one ActionGroup
// (tey/standards' ui.action-group), so a guest's two Buttons keep their own looks, 12px apart.
const source = readFileSync(new URL('../../resources/features/session-ui/pages/Workspace/Error/Page.vue.stub', import.meta.url), 'utf8');

test('the Error page is an EmptyState with its message and a recovery Button', () => {
    assert.match(source, /import \{ ActionGroup, Button, EmptyState, Page \} from '@kit\/ui';/);
    assert.match(source, /<EmptyState [^>]*data-error-state[^>]*>\s*<p role="alert">\{\{ message \}\}<\/p>\s*<template #action>\s*<ActionGroup class="justify-center">\s*<Button :href="primary.href" data-error-recovery>[^<]*<\/Button>\s*<Button v-if="guest"[^>]*data-error-home>[^<]*<\/Button>\s*<\/ActionGroup>\s*<\/template>/);
});

test('the Error page draws its own h1 only outside a shell that already titles it', () => {
    assert.match(source, /const ownHeading = computed\(\(\) => !inShell && !shellTitled\?\.value\);/);
    assert.match(source, /<h1 v-if="ownHeading"[^>]*data-error-heading>\{\{ title \}\}<\/h1>/);
});
