const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function setup(canShare = true) {
    const nodes = new Map();
    const shared = [];
    const revoked = [];
    const blobs = [];
    const document = {
        createElement(tag) {
            return { tag, style: {}, children: [], appendChild(child) { this.children.push(child); },
                remove() { nodes.delete(this.id); }, scrollIntoView() {} };
        },
        getElementById(id) { return nodes.get(id); },
        body: { insertBefore(node) { nodes.set(node.id, node); } },
    };
    const window = {};
    vm.runInNewContext(fs.readFileSync('public/js/invoice-download.js', 'utf8'), {
        window, document, File,
        navigator: canShare ? { canShare: () => true, share: async payload => shared.push(payload) } : {},
        URL: { createObjectURL(blob) { blobs.push(blob); return `blob:${blobs.length}`; }, revokeObjectURL(url) { revoked.push(url); } },
    });
    return { window, nodes, shared, revoked, blobs };
}

test('prepared PDF exposes a real save link without automatically sharing', async () => {
    const app = setup();
    const blob = new Blob(['%PDF-test'], { type: 'application/pdf' });
    app.window.presentInvoiceDownload(blob, 'invoice.pdf');
    const panel = app.nodes.get('invoice-file-ready');
    const save = panel.children.find(node => node.tag === 'a');
    assert.equal(save.download, 'invoice.pdf');
    assert.equal(save.href, 'blob:1');
    assert.equal(app.blobs[0], blob);
    assert.equal(app.shared.length, 0);
    await panel.children.find(node => node.tag === 'button').onclick();
    assert.equal(app.shared[0].files[0].name, 'invoice.pdf');
    assert.equal(await app.shared[0].files[0].text(), '%PDF-test');
});

test('PNG has a save link when file sharing is unavailable; replacing it releases old URL', () => {
    const app = setup(false);
    app.window.presentInvoiceDownload(new Blob(['png'], { type: 'image/png' }), 'invoice.png');
    assert.equal(app.nodes.get('invoice-file-ready').children.length, 2);
    app.window.presentInvoiceDownload(new Blob(['pdf'], { type: 'application/pdf' }), 'invoice.pdf');
    assert.deepEqual(app.revoked, ['blob:1']);
    assert.equal(app.nodes.get('invoice-file-ready').children[1].href, 'blob:2');
});

test('an empty file is not presented as a successful invoice', () => {
    const app = setup();
    assert.throws(() => app.window.presentInvoiceDownload(new Blob([]), 'invoice.png'), /empty/);
    assert.equal(app.nodes.size, 0);
});
