/* Only the signed parent origin and the actual embedding window may request a file. */
(function () {
    const origin = document.currentScript.dataset.parentOrigin;
    let busy = false;
    const send = data => window.parent.postMessage(data, origin);
    window.addEventListener('message', async event => {
        const data = event.data;
        if (event.source !== window.parent || event.origin !== origin || !data ||
            data.type !== 'invoice:download' || !['pdf', 'image'].includes(data.format) ||
            typeof data.requestId !== 'string' || busy) return;
        busy = true;
        try {
            const deliver = (blob, filename) => send({ type: 'invoice:file', requestId: data.requestId, blob, filename });
            const ok = await (data.format === 'pdf' ? window.downloadDirectPdf(deliver) : window.downloadImage(deliver));
            if (!ok) send({ type: 'invoice:error', requestId: data.requestId });
        } catch (_) {
            send({ type: 'invoice:error', requestId: data.requestId });
        } finally { busy = false; }
    });
    window.addEventListener('load', () => {
        const area = document.getElementById('invoiceArea');
        const resize = () => send({ type: 'invoice:ready', height: Math.ceil(area.getBoundingClientRect().height) + 4 });
        resize();
        if (typeof ResizeObserver !== 'undefined') new ResizeObserver(resize).observe(area);
    });
}());
