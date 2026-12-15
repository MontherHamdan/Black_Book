const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');

const source = readFileSync('public/js/order-show.js', 'utf8');
const field = 'designer_internal_files[]';

function setup({ maxFiles = 20, maxBytes = 2000000, failAt } = {}) {
    const requests = [];
    const messages = [];
    let change;
    let reloads = 0;
    const form = {
        action: '/orders/14/binding-tab', dataset: { maxFiles, maxBytes },
        addEventListener(event, handler) { if (event === 'change') change = handler; },
        reset() {},
    };
    runInNewContext(source, {
        document: {
            addEventListener: (_, handler) => handler(),
            getElementById: id => id === 'directUploadForm_internal' ? form : null,
            querySelector: () => null,
        },
        window: { location: { reload() { reloads++; } } },
        Swal: { fire: options => messages.push(options), update: options => messages.push(options) },
        FormData: class extends FormData {
            constructor() {
                super();
                this.set('_method', 'PUT');
                this.set('_token', 'token');
                this.append(field, new File([], ''));
            }
        },
        fetch: async (url, { body, method }) => {
            requests.push({ url, method, body });
            if (requests.length === failAt) return new Response('', { status: 413 });
            return Response.json({ uploaded: body.getAll(field).length });
        },
    });
    return { requests, messages, reloads: () => reloads, choose: files => change({ target: { name: field, files } }) };
}

test('selection sends the complete batch with the original file names and bytes', async () => {
    const app = setup();
    const files = [new File(['first'], '1.jpg'), new File(['second'], '2.png'), new File(['third'], '3.pdf')];
    await app.choose(files);
    assert.equal(app.requests.length, 1);
    const { url, method, body } = app.requests[0];
    assert.equal(url, '/orders/14/binding-tab');
    assert.equal(method, 'POST');
    assert.equal(body.get('_method'), 'PUT');
    assert.equal(body.get('_token'), 'token');
    assert.equal(body.get('internal_file_count'), '3');
    assert.deepEqual(body.getAll(field).map(file => file.name), ['1.jpg', '2.png', '3.pdf']);
    assert.deepEqual(await Promise.all(body.getAll(field).map(file => file.text())), ['first', 'second', 'third']);
    assert.equal(app.messages.at(-1).text, 'تم حفظ 3 من 3');
    assert.equal(app.reloads(), 1);
});

test('file count and byte limits split one selection in order, without duplicate submissions', async () => {
    const app = setup({ maxFiles: 2, maxBytes: 10000 });
    const files = [1, 1, 4000, 1].map((size, i) => new File([new Uint8Array(size)], i + '.jpg'));
    await Promise.all([app.choose(files), app.choose(files)]);
    assert.deepEqual(app.requests.map(({ body }) => body.getAll(field).map(file => file.name)),
        [['0.jpg', '1.jpg'], ['2.jpg'], ['3.jpg']]);
    assert.equal(app.reloads(), 1);
});

test('cancel or an oversized file sends nothing, and a failed batch stops at the last confirmed count', async () => {
    const app = setup({ maxFiles: 1, maxBytes: 10000, failAt: 2 });
    await app.choose([]);
    await app.choose([new File([new Uint8Array(10001)], 'large.jpg')]);
    assert.equal(app.requests.length, 0);
    assert.equal(app.reloads(), 0);
    await app.choose(['a', 'b', 'c'].map(name => new File([name], name + '.jpg')));
    assert.equal(app.requests.length, 2);
    assert.equal(app.messages.at(-1).icon, 'error');
    assert.equal(app.messages.at(-1).title, 'تم حفظ 1 من 3');
    assert.equal(app.reloads(), 1);
});
