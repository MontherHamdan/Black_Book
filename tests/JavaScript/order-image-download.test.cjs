const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { runInNewContext } = require('node:vm');

const source = readFileSync(resolve(__dirname, '../../public/js/order-show.js'), 'utf8');

for (const [buttonId, blockId] of [
    ['downloadCurrentFrontImage', 'frontImageBlock'],
    ['downloadCurrentFinalBackImage', 'finalBackImagesCarousel'],
    ['downloadCurrentInternalImage', 'internalImagesCarousel'],
    ['downloadCurrentAnotherImage', 'anotherDesignCarousel'],
]) {
    test(`${buttonId} downloads all 5 MB unchanged and keeps the original extension`, { timeout: 5000 }, async () => {
        const original = new Blob([Uint8Array.from({ length: 5 * 1024 * 1024 }, (_, i) => i % 256)], { type: 'image/png' });
        const originalUrl = 'https://example.test/storage/user_images/original.png';
        let clickHandler;
        let downloaded;
        let downloadLink;
        let finish;
        const completed = new Promise(resolve => { finish = resolve; });
        const document = {
            addEventListener: (_event, callback) => callback(),
            querySelector: () => null,
            getElementById: id => id === buttonId
                ? { addEventListener: (_event, callback) => { clickHandler = callback; } }
                : id === blockId ? { querySelector: () => ({ src: originalUrl }) } : null,
            createElement: tag => {
                // Any canvas conversion would fail: only an original-file download is allowed.
                assert.equal(tag, 'a');
                downloadLink = { click: () => finish() };
                return downloadLink;
            },
            body: { appendChild() {}, removeChild() {} },
        };
        runInNewContext(source, {
            document, URL, setTimeout,
            window: { location: { href: 'https://example.test/orders/14' }, URL: {
                createObjectURL: blob => { downloaded = blob; return 'blob:original'; },
                revokeObjectURL() {},
            } },
            fetch: async url => {
                assert.equal(url, originalUrl);
                return new Response(original);
            },
            console,
        });
        assert.equal(typeof clickHandler, 'function');
        clickHandler({ preventDefault() {} });
        await completed;
        assert.equal(downloadLink.download, 'original.png');
        assert.equal(downloaded.size, original.size);
        assert.equal(downloaded.type, original.type);
        assert.deepEqual(await downloaded.arrayBuffer(), await original.arrayBuffer());
    });
}
