import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

// InputRichText: the document rules (richText.ts) run here without tiptap or Vue; the editor wiring and the toolbar's accessibility are checked by source,
// comments stripped (no browser runner).
const kit = new URL('../../resources/js/components/Kit/', import.meta.url);
const read = path => readFileSync(new URL(path, kit), 'utf8');
const strip = s => s.replace(/<!--[\s\S]*?-->/g, '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/(^|[^:'"`])\/\/.*$/gm, '$1');
const dir = mkdtempSync(join(tmpdir(), 'kit-rich-text-'));
writeFileSync(join(dir, 'richText.ts'), read('Form/richText.ts'));
const { emptyDocument, isImageSource, isSafeLink, isSafeFontFamily, isSafeFontSize, splitImageFiles, toEditorDocument, fromEditorDocument, fileIntent, RICH_TEXT_TOOLS } = await import(pathToFileURL(join(dir, 'richText.ts')).href);

const text = (value, marks) => (marks ? { type: 'text', text: value, marks } : { type: 'text', text: value });
const doc = (...content) => ({ type: 'doc', content });
const paragraph = (...content) => (content.length ? { type: 'paragraph', content } : { type: 'paragraph' });

test('a document round-trips: inlineCode is the editor\'s code and back, and defaults are normalised', () => {
    const stored = doc(
        { type: 'heading', attrs: { level: 2 }, content: [text('Agenda')] },
        paragraph(text('Run '), text('npm ci', [{ type: 'inlineCode' }, { type: 'bold' }]), { type: 'hardBreak' }, text('see docs', [{ type: 'link', attrs: { href: '/docs' } }])),
        { type: 'orderedList', content: [{ type: 'listItem', content: [paragraph(text('one'))] }] },
        { type: 'blockquote', content: [paragraph(text('quoted', [{ type: 'strike' }, { type: 'italic' }]))] },
    );
    const editor = toEditorDocument(stored);
    assert.deepEqual(editor.content[1].content[1].marks, [{ type: 'code' }, { type: 'bold' }]);
    assert.deepEqual(editor.content[2].attrs, { start: 1 }, 'an ordered list starts at 1 unless it says otherwise');
    const back = fromEditorDocument(editor);
    assert.deepEqual(back.content[1].content[1].marks, [{ type: 'inlineCode' }, { type: 'bold' }]);
    assert.deepEqual(back.content[1].content[3].marks, [{ type: 'link', attrs: { href: '/docs', title: null } }], 'a link\'s title is null when absent');
    assert.deepEqual(fromEditorDocument(toEditorDocument(back)), back, 'normalising is stable');
});

test('null and an empty doc are the empty document', () => {
    assert.deepEqual(emptyDocument(), { type: 'doc', content: [{ type: 'paragraph' }] });
    assert.deepEqual(toEditorDocument(null), { type: 'doc', content: [{ type: 'paragraph' }] });
    assert.deepEqual(toEditorDocument({ type: 'doc', content: [] }), { type: 'doc', content: [{ type: 'paragraph' }] });
});

test('anything outside the subset throws, so the field reports content-error instead of dropping it', () => {
    const bad = {
        'a code block': doc({ type: 'codeBlock', content: [text('x')] }),
        'a level-1 heading': doc({ type: 'heading', attrs: { level: 1 }, content: [text('x')] }),
        'an image': doc(paragraph({ type: 'image', attrs: { src: 'x.png' } })),
        'underline': doc(paragraph(text('x', [{ type: 'underline' }]))),
        'a duplicate mark': doc(paragraph(text('x', [{ type: 'bold' }, { type: 'bold' }]))),
        'an extra attribute': doc({ type: 'paragraph', attrs: { align: 'center' } }),
        'an empty text node': doc(paragraph({ type: 'text', text: '' })),
        'an empty list': doc({ type: 'bulletList', content: [] }),
        'a list item starting with a list': doc({ type: 'bulletList', content: [{ type: 'listItem', content: [{ type: 'bulletList', content: [{ type: 'listItem', content: [paragraph()] }] }] }] }),
        'a start of 0': doc({ type: 'orderedList', attrs: { start: 0 }, content: [{ type: 'listItem', content: [paragraph()] }] }),
        'an unsafe link': doc(paragraph(text('x', [{ type: 'link', attrs: { href: 'javascript:alert(1)' } }]))),
        'not a doc': paragraph(text('x')),
    };
    for (const [name, value] of Object.entries(bad)) {
        assert.throws(() => toEditorDocument(value), Error, name);
    }
    let deep = paragraph(text('x'));
    for (let i = 0; i < 25; i++) deep = { type: 'blockquote', content: [deep] };
    assert.throws(() => toEditorDocument(doc(deep)), /oversized/, 'more than 20 levels');
});

test('isSafeLink: http(s), mailto, tel and relative links; no other scheme, credentials or smuggling', () => {
    for (const ok of ['https://example.com/a?b=1#c', 'http://example.com', 'mailto:ada@example.com', 'tel:+441234', '/docs', 'docs/page', '#section', '?q=1']) {
        assert.equal(isSafeLink(ok), true, ok);
    }
    for (const bad of ['', ' /docs', 'javascript:alert(1)', 'JAVASCRIPT:alert(1)', 'data:text/html,x', 'vbscript:x', '//evil.example', 'https://user:pass@example.com', 'https://a@example.com', 'https://', '/a b', '/a\\b', '/a%0ab', '/a%5cb', 'java\tscript:x', 'app://record/1']) {
        assert.equal(isSafeLink(bad), false, JSON.stringify(bad));
    }
    assert.equal(isSafeLink('app://record/12', /^app:\/\/record\/[0-9]+$/), true, 'the host\'s private pattern, when given');
    assert.equal(isSafeLink('app://other/12', /^app:\/\/record\/[0-9]+$/), false, 'only what the pattern names');
    const sticky = /^app:\/\/record\/[0-9]+$/g;
    assert.deepEqual([isSafeLink('app://record/12', sticky), isSafeLink('app://record/12', sticky), isSafeLink('app://record/12', /^app:\/\/record\/[0-9]+$/y)], [true, true, true], 'a /g or /y pattern gives the same answer every time');
    assert.equal(sticky.lastIndex, 0, 'and the host\'s pattern is left untouched');
});

test('the toolbar offers the documented tools, in order', () => {
    assert.deepEqual([...RICH_TEXT_TOOLS], ['heading1', 'heading2', 'heading3', 'heading4', 'heading5', 'heading6', 'bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'highlight', 'code', 'link', 'bulletList', 'orderedList', 'blockquote', 'codeBlock', 'horizontalRule', 'table', 'image', 'undo', 'redo']);
});

// allow: textAlign and textStyle, opted into per field for mirrored content. Off (the default) the strict subset is unchanged; on, each value is checked strictly.
const styled = (attrs) => doc(paragraph(text('Slide title', [{ type: 'textStyle', attrs }])));
const aligned = (textAlign) => doc({ type: 'paragraph', attrs: { textAlign }, content: [text('Centred')] });
const both = ['textAlign', 'textStyle'];

test('allow off (the default): textAlign and textStyle are refused, so such a document still reports content-error', () => {
    assert.throws(() => toEditorDocument(aligned('center')), /attributes/);
    assert.throws(() => toEditorDocument(doc({ type: 'heading', attrs: { level: 2, textAlign: 'right' }, content: [text('H')] })), /attributes/);
    assert.throws(() => toEditorDocument(styled({ color: '#ff0000' })), /mark/);
    assert.throws(() => toEditorDocument(styled({ color: '#ff0000' }), null, ['textAlign']), /mark/, 'textAlign alone does not admit textStyle');
    assert.throws(() => toEditorDocument(aligned('center'), null, ['textStyle']), /attributes/, 'and textStyle alone does not admit textAlign');
});

test('allow on: each textAlign and textStyle value round-trips', () => {
    for (const align of ['left', 'center', 'right', 'justify']) {
        const stored = aligned(align);
        assert.deepEqual(fromEditorDocument(toEditorDocument(stored, null, both), null, both), stored, align);
    }
    const heading = doc({ type: 'heading', attrs: { level: 3, textAlign: 'center' }, content: [text('H')] });
    assert.deepEqual(fromEditorDocument(toEditorDocument(heading, null, both), null, both), heading, 'a heading keeps its level and alignment');
    for (const attrs of [{ color: '#fff' }, { color: '#1a2B3c' }, { color: 'rgb(255, 0, 12)' }, { color: 'rgba(0,0,0,0.5)' }, { fontFamily: 'Open Sans, Arial, sans-serif' }, { fontFamily: "'Open Sans', Arial" }, { fontFamily: '"Roboto Slab", serif' }, { fontSize: '18pt' }, { fontSize: 2.27 }, { fontSize: 6.25 }, { color: '#172c40', fontFamily: 'sans', fontSize: 1.41 }, { fontFamily: 'display' }, { fontSize: '1.5rem' }, { color: '#000000', fontFamily: 'Roboto', fontSize: '24px' }]) {
        const stored = styled(attrs);
        const editor = toEditorDocument(stored, null, both);
        assert.deepEqual(editor.content[0].content[0].marks[0], { type: 'textStyle', attrs: { color: null, fontFamily: null, fontSize: null, ...attrs } }, 'the editor gets every style attribute, unset ones null');
        assert.deepEqual(fromEditorDocument(editor, null, both), stored, JSON.stringify(attrs));
    }
    const scaled = fromEditorDocument(toEditorDocument(styled({ fontSize: 2.27 }), null, both), null, both);
    assert.equal(scaled.content[0].content[0].marks[0].attrs.fontSize, 2.27, 'a bare number stays a number, not "2.27"');
    const cleared = { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'x', marks: [{ type: 'textStyle', attrs: { color: null, fontFamily: null, fontSize: null } }] }] }] };
    assert.deepEqual(fromEditorDocument(cleared, null, both), doc(paragraph(text('x'))), 'a style with every value cleared is dropped, not refused');
});

test('allow on: injection-shaped and out-of-range values are refused (content-error), never passed through as CSS', () => {
    const refusals = {
        color: ['red;background:url(x)', 'red', 'expression(alert(1))', '#ff0000;', '#ff00001', 'rgb(256,0,0)', 'rgba(0,0,0)', 'rgb(0,0,0,0.5)', 'rgba(0,0,0,2)', '}', 'var(--x)', '#fff }', 'url(x)', ''],
        fontFamily: ['"Open Sans\'', "'Arial", '"Open "Sans"', "'Open' Sans", 'Arial; color: red', "'Arial; color: red'", 'url(x)', 'expression(', 'Arial}', 'Arial)', '', ',', 'a,'.repeat(11) + 'b'],
        fontSize: [0, -1, 20.5, 1.2345, Infinity, NaN, '12', '12 px', '12px;', '0px', '500px', '13vh', 'calc(1px)', 'expression(1)', '-1px', '}', '12.12345px'],
    };
    for (const [attr, values] of Object.entries(refusals)) {
        for (const value of values) {
            assert.throws(() => toEditorDocument(styled({ [attr]: value }), null, both), /text style/, `${attr}: ${String(value)} with allow on`);
            assert.throws(() => toEditorDocument(styled({ [attr]: value })), Error, `${attr}: ${JSON.stringify(value)} with allow off`);
        }
    }
    assert.throws(() => toEditorDocument(styled({ color: '#fff', backgroundColor: '#000' }), null, both), /text style/, 'an attribute outside color, fontFamily and fontSize');
    assert.throws(() => toEditorDocument(styled({}), null, both), /text style/, 'an empty style');
    assert.throws(() => toEditorDocument(doc({ type: 'paragraph', attrs: { textAlign: 'center;color:red' }, content: [text('x')] }), null, both), /attributes/);
    assert.throws(() => toEditorDocument(doc({ type: 'paragraph', attrs: { textAlign: 'start' }, content: [text('x')] }), null, both), /attributes/, 'only left, center, right, justify');
    assert.throws(() => toEditorDocument(doc({ type: 'paragraph', attrs: { textAlign: 'left', indent: 2 }, content: [text('x')] }), null, both), /attributes/);
    assert.throws(() => toEditorDocument(doc({ type: 'blockquote', attrs: { textAlign: 'left' }, content: [paragraph(text('x'))] }), null, both), /attributes/, 'only paragraphs and headings align');
});

test('a unitless font size with up to three decimals passes despite floating point (2.03 * 1000 is not exact)', () => {
    // A mirrored deck's real scale values; 2.03 used to fail because 2.03 * 1000 === 2029.9999999999998.
    const real = [1.41, 1.48, 1.56, 1.64, 1.72, 1.8, 1.88, 1.95, 2.03, 2.11, 2.19, 2.27, 2.34, 2.42, 2.5, 2.58, 2.66, 2.73, 2.81, 3.13, 3.28, 3.44, 3.59, 3.75, 3.91, 4.22, 6.09, 6.25];
    for (const size of real) assert.equal(isSafeFontSize(size), true, String(size));
    for (const size of [0.001, 1.005, 19.999, 20]) assert.equal(isSafeFontSize(size), true, String(size));
    for (const size of [0, -1, 20.001, 2.0301, 1.23456, Number.NaN, Number.POSITIVE_INFINITY]) assert.equal(isSafeFontSize(size), false, String(size));
});

// Images: opt-in with allow 'image' and the host's imageSources pattern; a block whose src is the host's own reference, never a pasted URL.
const MEDIA = /^media:[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const UUID = '0b6c5a3e-1f2d-4c8e-9a7b-3d2e1f0a9b8c';
const withImage = (attrs, where = 'doc') => where === 'doc'
    ? { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'Before' }] }, { type: 'image', attrs }, { type: 'paragraph' }] }
    : { type: 'doc', content: [{ type: 'blockquote', content: [{ type: 'image', attrs }] }] };

test('an image block round-trips with images allowed and a matching source, at the top level and in a container', () => {
    for (const where of ['doc', 'blockquote']) {
        const stored = withImage({ src: `media:${UUID}`, alt: 'The roof' }, where);
        assert.deepEqual(fromEditorDocument(toEditorDocument(stored, null, ['image'], null, MEDIA), null, ['image'], null, MEDIA), stored, where);
    }
    const noAlt = withImage({ src: `media:${UUID}` });
    assert.deepEqual(toEditorDocument(noAlt, null, ['image'], null, MEDIA).content[1], { type: 'image', attrs: { src: `media:${UUID}`, alt: null } });
});

test('pasted or dropped files split into the images the editor uploads and the rest, still the host\'s file-intent', () => {
    const file = (name, type) => ({ name, type });
    const png = file('a.png', 'image/png');
    const jpg = file('b.jpg', 'image/jpeg');
    const svg = file('c.svg', 'image/svg+xml');
    const pdf = file('d.pdf', 'application/pdf');
    assert.deepEqual(splitImageFiles([png, pdf, jpg, svg]), { images: [png, jpg], rest: [pdf, svg] }, 'SVG is not an image here: it can carry script');
    // A HEIC photo, typed or with no type (some browsers give it none), is taken only when the field's types name it; SVG never is.
    const heic = file('IMG_0001.HEIC', 'image/heic');
    const untyped = file('IMG_0002.heic', '');
    const legacy = file('e.jpg', 'image/jpg');
    assert.deepEqual(splitImageFiles([heic, untyped, legacy]), { images: [legacy], rest: [heic, untyped] }, 'the default types take no HEIC, typed or not');
    assert.deepEqual(splitImageFiles([heic, untyped, png, svg], ['image/png', 'image/heic', 'image/svg+xml']), { images: [heic, untyped, png], rest: [svg] }, 'image/heic takes a HEIC file by its type or, with none, by its extension; SVG still never');
    assert.deepEqual(splitImageFiles([file('f.pdf', ''), file('g.heif', '')], ['image/heic']), { images: [], rest: [file('f.pdf', ''), file('g.heif', '')] }, 'an untyped file is matched only by an extension of a type the field takes');
});


// Fuller notes: headings, underline, codeBlock, horizontalRule, table, highlight, subscript and superscript, each opted into per field with `allow`.
const FULL = ['headings', 'underline', 'codeBlock', 'horizontalRule', 'table', 'highlight', 'subscript', 'superscript'];
const cell = (type, attrs, ...content) => (attrs ? { type, attrs, content } : { type, content });
const table = (...rows) => ({ type: 'table', content: rows.map(cells => ({ type: 'tableRow', content: cells })) });
const samples = {
    headings: doc({ type: 'heading', attrs: { level: 1 }, content: [text('Context')] }),
    underline: doc(paragraph(text('x', [{ type: 'underline' }]))),
    codeBlock: doc({ type: 'codeBlock', attrs: { language: 'ts' }, content: [text('const a = 1;')] }),
    horizontalRule: doc(paragraph(text('a')), { type: 'horizontalRule' }, paragraph(text('b'))),
    table: doc(table([cell('tableHeader', null, paragraph(text('H')))], [cell('tableCell', null, paragraph(text('C')))])),
    highlight: doc(paragraph(text('x', [{ type: 'highlight' }]))),
    subscript: doc(paragraph(text('2', [{ type: 'subscript' }]))),
    superscript: doc(paragraph(text('2', [{ type: 'superscript' }]))),
};

test('each fuller-notes node or mark is refused without its allow value and round-trips with it alone', () => {
    for (const [name, stored] of Object.entries(samples)) {
        assert.throws(() => toEditorDocument(stored), Error, `${name} off`);
        assert.throws(() => fromEditorDocument(toEditorDocument(stored, null, [name]), null, FULL.filter(other => other !== name)), Error, `${name}: the reverse path refuses it too`);
        for (const other of FULL.filter(other => other !== name)) assert.throws(() => toEditorDocument(stored, null, [other]), Error, `${name} with only ${other}`);
        assert.deepEqual(fromEditorDocument(toEditorDocument(stored, null, [name]), null, [name]), stored, name);
    }
    for (const level of [1, 4, 5, 6]) {
        const stored = doc({ type: 'heading', attrs: { level }, content: [text('H')] });
        assert.throws(() => toEditorDocument(stored), Error, `h${level} off`);
        assert.deepEqual(fromEditorDocument(toEditorDocument(stored, null, ['headings']), null, ['headings']), stored, `h${level}`);
    }
});

test('fuller notes: bad attributes and shapes are refused even with everything allowed', () => {
    const bad = {
        'heading level 7': doc({ type: 'heading', attrs: { level: 7 }, content: [text('x')] }),
        'heading level 0': doc({ type: 'heading', attrs: { level: 0 }, content: [text('x')] }),
        'colspan 0': doc(table([cell('tableCell', { colspan: 0 }, paragraph())])),
        'colspan 99': doc(table([cell('tableCell', { colspan: 99 }, paragraph())])),
        'rowspan 1.5': doc(table([cell('tableCell', { rowspan: 1.5 }, paragraph())])),
        'colwidth': doc(table([cell('tableCell', { colwidth: [100] }, paragraph())])),
        'a cell style': doc(table([cell('tableCell', { style: 'color:red' }, paragraph())])),
        'a cell outside a row': doc(cell('tableCell', null, paragraph())),
        'a paragraph in a row': doc({ type: 'table', content: [{ type: 'tableRow', content: [paragraph()] }] }),
        'an empty cell': doc(table([cell('tableCell', null)])),
        'an empty table': doc({ type: 'table', content: [] }),
        'a language with spaces': doc({ type: 'codeBlock', attrs: { language: 'java script' }, content: [text('x')] }),
        'a <script> language': doc({ type: 'codeBlock', attrs: { language: '<script>' }, content: [text('x')] }),
        'an upper-case language': doc({ type: 'codeBlock', attrs: { language: 'TS' }, content: [text('x')] }),
        'a long language': doc({ type: 'codeBlock', attrs: { language: 'a'.repeat(21) }, content: [text('x')] }),
        'marks in a code block': doc({ type: 'codeBlock', content: [text('x', [{ type: 'bold' }])] }),
        'a hard break in a code block': doc({ type: 'codeBlock', content: [{ type: 'hardBreak' }] }),
        'a rule with content': doc({ type: 'horizontalRule', content: [paragraph()] }),
        'a rule with attrs': doc({ type: 'horizontalRule', attrs: {} }),
        'an unsafe highlight colour': doc(paragraph(text('x', [{ type: 'highlight', attrs: { color: 'red;background:url(x)' } }]))),
        'a named highlight colour': doc(paragraph(text('x', [{ type: 'highlight', attrs: { color: 'red' } }]))),
        'a highlight attribute other than color': doc(paragraph(text('x', [{ type: 'highlight', attrs: { style: 'x' } }]))),
        'subscript and superscript together': doc(paragraph(text('x', [{ type: 'subscript' }, { type: 'superscript' }]))),
        'underline with attrs': doc(paragraph(text('x', [{ type: 'underline', attrs: {} }]))),
    };
    for (const [name, value] of Object.entries(bad)) assert.throws(() => toEditorDocument(value, null, FULL), Error, name);
    assert.deepEqual(toEditorDocument(doc(paragraph(text('x', [{ type: 'highlight', attrs: { color: '#ff0' } }]))), null, FULL).content[0].content[0].marks, [{ type: 'highlight', attrs: { color: '#ff0' } }]);
    const editorCell = { type: 'doc', content: [{ type: 'table', content: [{ type: 'tableRow', content: [{ type: 'tableCell', attrs: { colspan: 1, rowspan: 1, colwidth: [120] }, content: [{ type: 'paragraph' }] }] }] }] };
    assert.throws(() => fromEditorDocument(editorCell, null, FULL), Error, 'a width the editor set is refused, not dropped');
});

test('a full ops-style document round-trips unchanged with everything allowed', () => {
    const stored = doc(
        { type: 'heading', attrs: { level: 1 }, content: [text('Project context')] },
        { type: 'heading', attrs: { level: 5 }, content: [text('Stack')] },
        paragraph(text('Use '), text('H'), text('2', [{ type: 'subscript' }]), text('O and x'), text('2', [{ type: 'superscript' }]), text(' with '), text('care', [{ type: 'underline' }, { type: 'highlight' }]), text(' now', [{ type: 'highlight', attrs: { color: 'rgb(255, 240, 0)' } }])),
        { type: 'codeBlock', attrs: { language: 'c++' }, content: [text('int main() {}\n')] },
        { type: 'codeBlock', content: [text('plain')] },
        { type: 'horizontalRule' },
        table(
            [cell('tableHeader', null, paragraph(text('Service'))), cell('tableHeader', null, paragraph(text('Owner')))],
            [cell('tableCell', { colspan: 2 }, paragraph(text('Billing', [{ type: 'bold' }])))],
            [cell('tableCell', { rowspan: 2 }, { type: 'bulletList', content: [{ type: 'listItem', content: [paragraph(text('a'))] }] }), cell('tableCell', null, paragraph())],
        ),
    );
    const editor = toEditorDocument(stored, null, FULL);
    assert.deepEqual(editor.content[6].content[0].content[0].attrs, { colspan: 1, rowspan: 1 }, 'the editor gets default spans');
    assert.deepEqual(editor.content[4].attrs, { language: null });
    assert.deepEqual(fromEditorDocument(editor, null, FULL), stored);
    assert.throws(() => toEditorDocument(stored), Error, 'and none of it passes without allow');
});

test('isSafeCodeLanguage and isSafeCellSpan', async () => {
    const { isSafeCodeLanguage, isSafeCellSpan } = await import(pathToFileURL(join(dir, 'richText.ts')).href);
    for (const ok of ['ts', 'c++', 'c#', 'objective-c', 'x86']) assert.equal(isSafeCodeLanguage(ok), true, ok);
    for (const bad of ['', 'Ts', 'a b', '<script>', 'a'.repeat(21), 'js;', null, 1]) assert.equal(isSafeCodeLanguage(bad), false, String(bad));
    for (const ok of [1, 2, 20]) assert.equal(isSafeCellSpan(ok), true);
    for (const bad of [0, 21, 99, -1, 1.5, '2', null]) assert.equal(isSafeCellSpan(bad), false, String(bad));
});
