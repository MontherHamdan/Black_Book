const test = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');

const script = readFileSync('public/js/order-internal-images-svg.js', 'utf8');

function setup(urls, { http = false, slow = false, decoration = null, download = false, landscape = false } = {}) {
    const copies = [];
    const downloads = [];
    const record = text => copies.push(decoration ? text : JSON.parse(text));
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
        classList: { contains: name => (!!decoration && name === 'js-copy-decoration-svg-btn')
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
    class ClipboardItem {
        constructor(data) { this.data = data; }
    }
    runInNewContext(script, {
        window: { orderShowConfig: { orderId: 42, internalImageUrls: urls, decorationSvgUrl: '/art' }, ClipboardItem },
        document,
        navigator: http ? {} : { clipboard: { async write([item]) {
            const blob = await item.data['text/plain'];
            record(await blob.text());
        } } },
        fetch: async url => {
            requests.push(url);
            if (url === '/art') return decoration;
            return url === 'missing' ? new Response(null, { status: 404 })
                : new Response(url, { headers: { 'Content-Type': 'image/' + url.split('.')[1] } });
        },
        URL, Blob, Image, FileReader, ClipboardItem,
        XMLSerializer: class { serializeToString(root) { return JSON.stringify(root); } },
        clearTimeout, setTimeout() {}, Swal: { fire: ({ text, preConfirm }) => {
            if (!preConfirm) return errors.push(text);
            needsClick = false;
            return { isConfirmed: preConfirm() };
        } },
    });
    return { button, copies, downloads, errors, listeners, requests };
}

test('decoration copy uses the downloaded artwork on HTTP and HTTPS, independently of photos and labels', async () => {
    const artwork = '<svg><path id="name" d="M1 2L3 4"/></svg>';
    for (const http of [false, true]) {
        const decoration = new Response(artwork, { headers: { 'Content-Type': 'image/svg+xml; charset=utf-8' } });
        const { button, requests, copies, errors } = setup(['photo.png'], { http, decoration });
        await button.click();
        assert.deepEqual(requests, ['/art']);
        assert.deepEqual(copies, [artwork]);
        assert.deepEqual(errors, []);
    }
});

test('a missing decoration or redirected login page cannot replace the clipboard with labels or HTML', async () => {
    for (const decoration of [new Response(null, { status: 404 }), new Response('<html>Login</html>')]) {
        const { button, copies, errors } = setup([], { decoration });
        await button.click();
        assert.deepEqual(copies, []);
        assert.match(errors[0], /الزخرفة/);
        assert.equal(button.disabled, false);
    }
});

test('copy contains only the photos in order with no space reserved for labels', async () => {
    const urls = ['first.jpeg', 'second.png', 'third.jpeg'];
    const { button, copies, errors } = setup(urls);
    await button.click();
    assert.deepEqual(errors, []);
    assert.equal(copies.length, 1);
    const { children, width, height } = copies[0];
    assert.equal(children.length, urls.length);
    assert.equal(children[0].x, '0');
    assert.equal(children[0].y, '0');
    assert.equal(copies[0].viewBox, '0 0 1120 2220');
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

test('download matches copy and fits one landscape image exactly', async () => {
    const urls = ['photo.jpeg'];
    const copy = setup(urls, { landscape: true });
    const download = setup(urls, { landscape: true, download: true });
    await copy.button.click();
    await download.button.click();
    const [file] = download.downloads;
    assert.equal(file.download, 'InternalImages_Order_42.svg');
    try {
        const svg = await (await fetch(file.href)).json();
        assert.deepEqual(svg, copy.copies[0]);
        assert.equal(svg.viewBox, '0 0 1100 550');
        assert.deepEqual(svg.children.map(child => child.tag), ['image']);
        assert.equal(svg.children[0].x, '0');
        assert.equal(svg.children[0].y, '0');
    } finally {
        URL.revokeObjectURL(file.href);
    }
});

test('a missing photo identifies its position and prevents a partial clipboard write', async () => {
    const { button, copies, errors } = setup(['first.jpeg', 'missing', 'third.png']);
    await button.click();
    assert.deepEqual(copies, []);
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
        assert.deepEqual(local.requests, urls);
        assert.equal(local.listeners.size, 0);
        assert.equal(local.button.disabled, false);
    }
});
