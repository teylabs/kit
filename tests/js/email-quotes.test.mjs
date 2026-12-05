import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

// EmailMessage quoted replies: emailQuotes.ts (plain TypeScript) runs here without a DOM on synthetic replies.
const kit = new URL('../../resources/js/components/Kit/', import.meta.url);
const dir = mkdtempSync(join(tmpdir(), 'kit-email-quotes-'));
writeFileSync(join(dir, 'emailQuotes.ts'), readFileSync(new URL('Text/emailQuotes.ts', kit), 'utf8'));
const { splitQuotes, quoteSummary } = await import(pathToFileURL(join(dir, 'emailQuotes.ts')).href);

test('a Gmail reply: the attribution and its quote fold, one "> " level removed', () => {
    const split = splitQuotes('Sounds good, Tuesday works.\n\nRobin\n\nOn Mon, Nov 9, 2026 at 3:14 PM Ana Lopez <ana@example.test> wrote:\n> Can we meet Tuesday?\n>\n> > Older line\n');
    assert.equal(split.body, 'Sounds good, Tuesday works.\n\nRobin');
    assert.equal(split.attribution, 'On Mon, Nov 9, 2026 at 3:14 PM Ana Lopez <ana@example.test> wrote:');
    assert.equal(split.quoted, 'Can we meet Tuesday?\n\n> Older line');
});

test('an attribution wrapped over two lines is one attribution', () => {
    const split = splitQuotes('Yes.\n\nOn Mon, Nov 9, 2026 at 3:14 PM, Ana Lopez <ana@example.test>\nwrote:\n\n> Tuesday?');
    assert.equal(split.body, 'Yes.');
    assert.match(split.attribution, /^On Mon.*<ana@example\.test> wrote:$/);
    assert.equal(split.quoted, 'Tuesday?');
});

test('quoted lines with no attribution still fold; inline replies after a quote are left alone', () => {
    assert.deepEqual(splitQuotes('Thanks.\n> earlier\n> text'), { body: 'Thanks.', attribution: null, quoted: 'earlier\ntext' });
    const inline = '> Tuesday?\nYes, Tuesday.\n> 10am?\nBetter at 11.';
    assert.deepEqual(splitQuotes(inline), { body: inline, attribution: null, quoted: null });
    assert.deepEqual(splitQuotes('No quote here.'), { body: 'No quote here.', attribution: null, quoted: null });
});

test('the summary names the sender when the attribution has one', () => {
    assert.equal(quoteSummary('On Mon, Nov 9, 2026 at 3:14 PM, Ana Lopez <ana@example.test> wrote:'), 'Earlier message from Ana Lopez');
    assert.equal(quoteSummary(null), 'Earlier message');
});
