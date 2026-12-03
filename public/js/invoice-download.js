/* A prepared file needs a fresh tap for saving/sharing in mobile browsers. */
(function () {
    let fileUrl;

    window.presentInvoiceDownload = function (blob, filename) {
        if (!blob || !blob.size) throw new Error('Invoice file is empty');
        const previous = document.getElementById('invoice-file-ready');
        if (previous) previous.remove();
        if (fileUrl) URL.revokeObjectURL(fileUrl);
        fileUrl = URL.createObjectURL(blob);

        const panel = document.createElement('div');
        panel.id = 'invoice-file-ready';
        panel.className = 'no-print';
        panel.style.cssText = 'position:sticky;top:0;z-index:100;background:#fff;padding:20px;text-align:center;border:2px solid #D1232A;margin:16px;';
        const message = document.createElement('p');
        message.textContent = 'الفاتورة جاهزة. اضغط حفظ الملف، أو مشاركة لحفظها على جهازك.';
        panel.appendChild(message);

        const save = document.createElement('a');
        save.href = fileUrl;
        save.download = filename;
        save.textContent = 'حفظ الملف';
        save.className = 'btn-action btn-download-pdf';
        panel.appendChild(save);

        if (typeof File === 'function' && navigator.canShare && navigator.share) {
            const file = new File([blob], filename, { type: blob.type });
            if (navigator.canShare({ files: [file] })) {
                const share = document.createElement('button');
                share.type = 'button';
                share.textContent = 'مشاركة / حفظ على الجهاز';
                share.className = 'btn-action btn-download-image';
                share.onclick = async function () {
                    try {
                        await navigator.share({ files: [file], title: 'فاتورة Black Book' });
                    } catch (error) {
                        if (error.name !== 'AbortError') message.textContent = 'تعذرت المشاركة. استخدم حفظ الملف أو افتح الصفحة في Safari.';
                    }
                };
                panel.appendChild(share);
            }
        }

        document.body.insertBefore(panel, document.getElementById('invoiceArea'));
        panel.scrollIntoView({ block: 'start' });
    };
}());
