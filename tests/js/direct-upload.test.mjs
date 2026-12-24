import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';

// The stub is TypeScript with a .stub suffix; node strips types from a plain .ts copy. The transport is faked: no network.
const dir = mkdtempSync(join(tmpdir(), 'kit-direct-upload-'));
// pageIdentity reads the Inertia page; here it is a stand-in that names user 7 in workspace 3, as a page's kitSession would.
writeFileSync(join(dir, 'pageIdentity.ts'), "export const kitPageHeaders = () => ({ 'X-Kit-Page-User': '7', 'X-Kit-Page-Workspace': '3' });\n");
writeFileSync(
    join(dir, 'directUpload.ts'),
    readFileSync(
        new URL(
            '../../resources/js/components/Kit/Form/directUpload.ts',
            import.meta.url,
        ),
        'utf8',
    ).replace("from './pageIdentity';", "from './pageIdentity.ts';"),
);
const { directUpload, mutationFor, DirectUploadError, browserTransport } =
    await import(pathToFileURL(join(dir, 'directUpload.ts')).href);

test('the browser transport sends the page\'s own person and workspace (kitPageHeaders) with each request to the kit, so a stale page\'s upload is refused like its save', async () => {
    const sent = [];
    const original = globalThis.fetch;
    globalThis.fetch = async (url, init) => {
        sent.push(init.headers);
        return new Response('{}', { status: 200, headers: { 'content-type': 'application/json' } });
    };
    try {
        await browserTransport.json('/uploads', { a: 1 });
        await browserTransport.form('/uploads/confirm', new FormData());
    } finally {
        globalThis.fetch = original;
    }
    assert.equal(sent.length, 2);
    for (const headers of sent) {
        assert.equal(headers['X-Kit-Page-User'], '7');
        assert.equal(headers['X-Kit-Page-Workspace'], '3');
        assert.equal(headers.Accept, 'application/json');
    }
});

const routes = { request: '/uploads', confirm: '/uploads/confirm' };
function fake(
    ticket,
    { putStatus = 200, confirmStatus = 200, requestStatus = 200 } = {},
) {
    const calls = [];
    return {
        calls,
        json: async (url, body) => {
            calls.push(['json', url, body]);
            return url === routes.request
                ? { status: requestStatus, body: ticket }
                : { status: confirmStatus, body: { id: body.id, ready: true } };
        },
        form: async (url, body) => {
            calls.push([
                'form',
                url,
                body.get('id'),
                body.get('file')?.size,
                body.get('file_name'),
            ]);
            return {
                status: confirmStatus,
                body: { id: body.get('id'), ready: true },
            };
        },
        put: async (url, file, headers, progress) => {
            calls.push(['put', url, headers]);
            progress(file.size / 2);
            progress(file.size);
            return putStatus;
        },
        digest: async () => 'ab'.repeat(32),
    };
}
const file = () => new File(['hello'], 'a.png', { type: 'image/png' });

test('a PUT ticket uploads straight to the bucket with the signed headers and progress, then confirms', async () => {
    const transport = fake({
        id: 'u1',
        status: 'pending',
        method: 'PUT',
        url: 'https://bucket.test/k',
        headers: { 'Content-Type': 'image/png' },
    });
    const seen = [];
    const result = await directUpload(
        file(),
        routes,
        (fraction) => seen.push(fraction),
        transport,
    );
    assert.deepEqual(transport.calls[0][2], {
        mime: 'image/png',
        bytes: 5,
        sha256: 'ab'.repeat(32),
        mutation_id: transport.calls[0][2].mutation_id,
        file_name: 'a.png',
    });
    assert.deepEqual(transport.calls[1], [
        'put',
        'https://bucket.test/k',
        { 'Content-Type': 'image/png' },
    ]);
    assert.deepEqual(transport.calls[2], [
        'json',
        routes.confirm,
        { id: 'u1', file_name: 'a.png' },
    ]);
    assert.deepEqual(seen, [0.5, 1, 1]);
    assert.deepEqual(result, { id: 'u1', ready: true });
});

test('a POST ticket sends the file as multipart to the confirm route; a ready ticket only confirms', async () => {
    const post = fake({
        id: 'u2',
        status: 'pending',
        method: 'POST',
        url: null,
        headers: {},
    });
    await directUpload(file(), routes, undefined, post);
    assert.deepEqual(post.calls[1], ['form', routes.confirm, 'u2', 5, 'a.png']);
    const ready = fake({
        id: 'u3',
        status: 'ready',
        method: null,
        url: null,
        headers: {},
    });
    await directUpload(file(), routes, undefined, ready);
    assert.deepEqual(
        ready.calls.map((call) => call[0]),
        ['json', 'json'],
    );
    assert.deepEqual(
        ready.calls[1][2],
        { id: 'u3', file_name: 'a.png' },
        "the confirm carries the File's own name",
    );
});

test('a retry of the same file replays its mutation id; another file gets its own', () => {
    const one = file();
    assert.equal(mutationFor(one), mutationFor(one));
    assert.notEqual(mutationFor(one), mutationFor(file()));
});

test('a failed step rejects with the step and status, and nothing after it runs', async () => {
    const put = fake(
        {
            id: 'u4',
            status: 'pending',
            method: 'PUT',
            url: 'https://bucket.test/k',
            headers: {},
        },
        { putStatus: 403 },
    );
    await assert.rejects(
        directUpload(file(), routes, undefined, put),
        (error) =>
            error instanceof DirectUploadError &&
            error.step === 'upload' &&
            error.status === 403,
    );
    assert.equal(put.calls.length, 2);
    const request = fake(null, { requestStatus: 422 });
    await assert.rejects(
        directUpload(file(), routes, undefined, request),
        (error) => error.step === 'request',
    );
});

test('ticket/register routes upload the same way, and a file over maxBytes is refused by name before any request', async () => {
    const { UploadTooLargeError, tooLarge } = await import(
        pathToFileURL(join(dir, 'directUpload.ts')).href
    );
    const transport = fake({
        id: 'u9',
        status: 'pending',
        method: 'PUT',
        url: 'https://bucket.test/k',
        headers: {},
    });
    const named = {
        ticket: '/uploads',
        register: '/uploads/confirm',
        maxBytes: 1024 * 1024,
    };
    const result = await directUpload(file(), named, () => {}, transport);
    assert.deepEqual(result, { id: 'u9', ready: true });
    assert.equal(transport.calls[0][1], '/uploads');
    const big = new File([new Uint8Array(2 * 1024 * 1024)], 'big.jpg', {
        type: 'image/jpeg',
    });
    const quiet = fake({});
    await assert.rejects(
        directUpload(big, named, () => {}, quiet),
        (error) =>
            error instanceof UploadTooLargeError &&
            error.message === 'big.jpg is larger than 1 MB',
    );
    assert.equal(quiet.calls.length, 0);
    assert.equal(
        tooLarge(big, 1.5 * 1024 * 1024),
        'big.jpg is larger than 1.5 MB',
    );
    assert.equal(tooLarge(file(), null), null);
});
