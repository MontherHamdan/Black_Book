const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

test('embedded PDF and PNG are sent back to the trusted parent without navigation', async () => {
    const listeners = {};
    const sent = [];
    const parent = { postMessage: (data, origin) => sent.push({ data, origin }) };
    const window = {
        parent, addEventListener: (name, callback) => { listeners[name] = callback; },
        downloadDirectPdf: async deliver => { deliver(new Blob(['pdf'], { type: 'application/pdf' }), 'invoice.pdf'); return true; },
        downloadImage: async deliver => { deliver(new Blob(['png'], { type: 'image/png' }), 'invoice.png'); return true; },
    };
    const document = { currentScript: { dataset: { parentOrigin: 'https://shop.example' } }, getElementById: () => ({ getBoundingClientRect: () => ({ height: 900 }) }) };
    vm.runInNewContext(fs.readFileSync('public/js/invoice-embed.js', 'utf8'), { window, document });
    listeners.load();
    assert.equal(sent[0].data.type, 'invoice:ready');
    sent.length = 0;
    const request = { source: parent, origin: 'https://shop.example', data: { type: 'invoice:download', format: 'pdf', requestId: '1' } };
    await listeners.message({ ...request, origin: 'https://other.example' });
    await listeners.message({ ...request, source: {} });
    assert.equal(sent.length, 0);
    await listeners.message(request);
    assert.equal(sent[0].data.blob.type, 'application/pdf');
    assert.equal(sent[0].data.requestId, '1');
    assert.equal(sent[0].origin, 'https://shop.example');
    await listeners.message({ ...request, data: { ...request.data, format: 'image', requestId: '2' } });
    assert.equal(sent[1].data.blob.type, 'image/png');
    window.downloadDirectPdf = async () => false;
    await listeners.message(request);
    assert.equal(sent[2].data.type, 'invoice:error');
});
