const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');

const script = readFileSync('public/js/order-internal-images-svg.js', 'utf8');
const photoLabel = '<svg><text class="vertical-text" transform="rotate(-90)">في البداية</text></svg>';

function setup(urls, { http = false, slow = false, decoration = null, label = photoLabel, download = false, landscape = false } = {}) {
    const copies = [];
    const downloads = [];
    const record = text => copies.push(text);
    const errors = [];
    const listeners = new Map();
    const requests = [];
    let needsClick = slow;
    const document = {
        querySelectorAll: () => [button],
        createElement(tag) {
            assert.equal(tag, 'a');
            return { click() { downloads.push(this); } };
        },
        addEventListener: (name, handler) => listeners.set(name, handler),
        removeEventListener: (name, handler) => {
            if (listeners.get(name) === handler) listeners.delete(name);
        },
        execCommand(command) {
            assert.equal(command, 'copy');
            if (needsClick) return false;
            listeners.get('copy')({
                clipboardData: { setData(type, text) {
                    assert.equal(type, 'text/plain');
                    record(text);
                } },
                preventDefault() {},
            });
            return true;
        },
    };
    const button = {
        classList: { contains: name => (decoration !== null && name === 'js-copy-decoration-svg-btn')
            || (download && name === 'js-download-internal-images-svg-btn') },
        addEventListener(_, handler) { this.click = handler; },
    };
    const attributes = {
        setAttribute(key, value) { this[key] = String(value); },
        setAttributeNS(_, key, value) { this.setAttribute(key, value); },
    };
    // Record the elements sent to the browser's XML serializer.
    document.implementation = {
        createDocument(namespaceURI, tag) {
            assert.equal(namespaceURI, 'http://www.w3.org/2000/svg');
            assert.equal(tag, 'svg');
            return {
                documentElement: {
                    ...attributes, namespaceURI,
                    children: [],
                    appendChild(child) { this.children.push(child); },
                },
                createElementNS: (_, tag) => ({ ...attributes, tag }),
            };
        }
    };
    class FileReader {
        async readAsDataURL(blob) {
            this.result = 'data:' + blob.type + ';base64,' + Buffer.from(await blob.arrayBuffer()).toString('base64');
            this.onload();
        }
    }
    class Image {
        naturalWidth = landscape ? 800 : 400;
        naturalHeight = landscape ? 400 : 800;
        async decode() {}
    }
    runInNewContext(script, {
        window: { orderShowConfig: {
            orderId: 42, internalImageUrls: urls, internalImagesLabelSvg: label,
            decorationDesignSvg: decoration ?? '<svg><text>مزخرف</text></svg>',
        } },
        document,
        navigator: http ? {} : { clipboard: { writeText: record } },
        fetch: async url => {
            requests.push(url);
            return url === 'missing' ? new Response(null, { status: 404 })
                : new Response(url, { headers: { 'Content-Type': 'image/' + url.split('.')[1] } });
        },
        URL, Blob, Image, FileReader,
        XMLSerializer: class { serializeToString(root) { return JSON.stringify(root); } },
        clearTimeout, setTimeout() {}, Swal: { fire: ({ text, preConfirm }) => {
            if (!preConfirm) return errors.push(text);
            needsClick = false;
            return { isConfirmed: preConfirm() };
        } },
    });
    return { button, copies, downloads, errors, listeners, requests };
}

test('decoration copy uses the vertical order template without fetching artwork or photos', async () => {
    const decoration = '<svg><text class="vertical-text" transform="rotate(-90)">١٥٠</text></svg>';
    for (const http of [false, true]) {
        const { button, requests, copies, errors } = setup(['photo.png'], { http, decoration });
        await button.click();
        assert.deepEqual(requests, []);
        assert.deepEqual(copies, [decoration]);
        assert.deepEqual(errors, []);
    }
});

test('a missing decoration template leaves the clipboard alone', async () => {
    const { button, copies, requests } = setup(['photo.png'], { decoration: '' });
    await button.click();
    assert.deepEqual(copies, []);
    assert.deepEqual(requests, []);
});

test('photo copy uses only the placement label even if a photo cannot be fetched', async () => {
    const { button, copies, downloads, requests, errors } = setup(['missing']);
    await button.click();
    assert.deepEqual(copies, [photoLabel]);
    assert.deepEqual(downloads, []);
    assert.deepEqual(requests, []);
    assert.deepEqual(errors, []);
});

test('a missing photo label never copies the decoration or the photos', async () => {
    const { button, copies, requests } = setup(['photo.png'], { label: '' });
    await button.click();
    assert.deepEqual(copies, []);
    assert.deepEqual(requests, []);
});

test('download contains only the photos in order with no space reserved for labels', async t => {
    const urls = ['first.jpeg', 'second.png', 'third.jpeg'];
    const { button, copies, downloads, errors } = setup(urls, { download: true });
    await button.click();
    assert.deepEqual(errors, []);
    assert.deepEqual(copies, []);
    assert.equal(downloads.length, 1);
    t.after(() => URL.revokeObjectURL(downloads[0].href));
    const { children, width, height, viewBox } = await (await fetch(downloads[0].href)).json();
    assert.equal(children.length, urls.length);
    assert.equal(children[0].x, '0');
    assert.equal(children[0].y, '0');
    assert.equal(viewBox, '0 0 1120 2220');
    children.forEach((photo, i) => {
        assert.equal(photo.tag, 'image');
        assert.equal(photo['xlink:href'], 'data:image/' + urls[i].split('.')[1] + ';base64,' + Buffer.from(urls[i]).toString('base64'));
        assert.equal(photo.width / photo.height, 0.5);
        assert.ok(+photo.x >= 0 && +photo.x + +photo.width <= +width);
        assert.ok(+photo.y >= 0 && +photo.y + +photo.height <= +height);
    });
    assert.ok(+children[1].x >= +children[0].x + +children[0].width);
    assert.ok(+children[2].y >= +children[0].y + +children[0].height);
});

test('download fits one landscape image exactly even without a label template', async () => {
    const urls = ['photo.jpeg'];
    const download = setup(urls, { landscape: true, download: true, label: '' });
    await download.button.click();
    const [file] = download.downloads;
    assert.equal(file.download, 'InternalImages_Order_42.svg');
    try {
        const svg = await (await fetch(file.href)).json();
        assert.equal(svg.viewBox, '0 0 1100 550');
        assert.deepEqual(svg.children.map(child => child.tag), ['image']);
        assert.equal(svg.children[0].x, '0');
        assert.equal(svg.children[0].y, '0');
    } finally {
        URL.revokeObjectURL(file.href);
    }
});

test('a missing photo identifies its position and prevents a partial download', async () => {
    const { button, downloads, errors } = setup(['first.jpeg', 'missing', 'third.png'], { download: true });
    await button.click();
    assert.deepEqual(downloads, []);
    assert.match(errors[0], /رقم 2/);
    assert.equal(button.disabled, false);
});

test('HTTP copies the same SVG as HTTPS without leaving a copy listener behind', async () => {
    const urls = ['first.jpeg', 'second.png'];
    const secure = setup(urls);
    await secure.button.click();
    for (const slow of [false, true]) {
        const local = setup(urls, { http: true, slow });
        await local.button.click();
        assert.deepEqual(local.errors, []);
        assert.deepEqual(local.copies, secure.copies);
        assert.deepEqual(local.requests, []);
        assert.equal(local.listeners.size, 0);
        assert.equal(local.button.disabled, false);
    }
});
