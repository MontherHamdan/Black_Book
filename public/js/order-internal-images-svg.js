(() => {
    'use strict';

    const { orderId, internalImageUrls, decorationSvgUrl } = window.orderShowConfig;
    const actions = document.querySelectorAll('.js-copy-internal-images-svg-btn, .js-download-internal-images-svg-btn, .js-copy-decoration-svg-btn');
    const xlink = 'http://www.w3.org/1999/xlink';

    function dataUrl(blob) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = () => reject(reader.error);
            reader.readAsDataURL(blob);
        });
    }

    async function loadPhoto(url) {
        if (!url) throw new Error('Missing image URL');
        const response = await fetch(url, { credentials: 'same-origin' });
        if (!response.ok) throw new Error('HTTP ' + response.status);
        const blob = await response.blob();
        const photo = new Image();
        photo.src = URL.createObjectURL(blob);
        try {
            await photo.decode();
            const width = photo.naturalWidth;
            const height = photo.naturalHeight;
            if (!width || !height) throw new Error('Invalid image dimensions');

            // Keep original JPEG/PNG bytes. Embed WebP and GIF as full-resolution
            // PNGs so Illustrator doesn't need a separate decoder or linked file.
            if (blob.type === 'image/jpeg' || blob.type === 'image/png') {
                return { width, height, src: await dataUrl(blob) };
            }
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(photo, 0, 0);
            const src = canvas.toDataURL('image/png');
            if (src === 'data:,') throw new Error('PNG conversion failed');
            return { width, height, src };
        } finally {
            URL.revokeObjectURL(photo.src);
        }
    }

    async function loadDecorationSvg() {
        const response = await fetch(decorationSvgUrl, { credentials: 'same-origin', headers: { Accept: 'image/svg+xml' } });
        if (!response.ok || !response.headers.get('Content-Type')?.startsWith('image/svg+xml')) {
            throw new Error('تعذّر تحميل الزخرفة. تأكد من رفع ملف SVG يحتوي على الرسم.');
        }
        return response.text();
    }

    async function buildImagesSvg(progress) {
        if (!internalImageUrls?.length) {
            throw new Error('لا توجد صور داخلية للتصدير.');
        }

        const doc = document.implementation.createDocument('http://www.w3.org/2000/svg', 'svg', null);
        const svg = doc.documentElement;
        svg.setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xlink', xlink);
        const maxSide = 1100;
        const gap = 20;
        const columns = Math.ceil(Math.sqrt(internalImageUrls.length));
        let x = 0;
        let y = 0;
        let right = 0;
        let rowHeight = 0;

        // Decode one original at a time. Only the SVG display size is scaled.
        for (const [index, url] of internalImageUrls.entries()) {
            progress(index + 1, internalImageUrls.length);
            let photo;
            try {
                photo = await loadPhoto(url);
            } catch {
                throw new Error(`تعذّر تحميل الصورة الداخلية رقم ${index + 1}. تأكد من توفرها وحاول مرة أخرى.`);
            }
            if (index && index % columns === 0) {
                x = 0;
                y += rowHeight + gap;
                rowHeight = 0;
            }
            const scale = maxSide / Math.max(photo.width, photo.height);
            const width = photo.width * scale;
            const height = photo.height * scale;
            const image = doc.createElementNS(svg.namespaceURI, 'image');
            image.setAttribute('id', 'photo-' + (index + 1));
            image.setAttribute('x', x);
            image.setAttribute('y', y);
            image.setAttribute('width', width);
            image.setAttribute('height', height);
            image.setAttributeNS(xlink, 'xlink:href', photo.src);
            svg.appendChild(image);
            right = Math.max(right, x + width);
            rowHeight = Math.max(rowHeight, height);
            x += width + gap;
        }
        const height = y + rowHeight;
        svg.setAttribute('width', right);
        svg.setAttribute('height', height);
        svg.setAttribute('viewBox', `0 0 ${right} ${height}`);
        return new XMLSerializer().serializeToString(svg);
    }

    // HTTP development hosts lack navigator.clipboard. Use the native copy
    // event without rendering a potentially very large SVG in a text field.
    function copyWithEvent(text) {
        let supplied = false;
        const onCopy = event => {
            if (!event.clipboardData) return;
            event.clipboardData.setData('text/plain', text);
            event.preventDefault();
            supplied = true;
        };
        document.addEventListener('copy', onCopy);
        try {
            return document.execCommand('copy') && supplied;
        } catch {
            return false;
        } finally {
            document.removeEventListener('copy', onCopy);
        }
    }

    async function copySvg(svg, filename) {
        const clipboard = navigator.clipboard;
        if (clipboard?.write && window.ClipboardItem) {
            // Start the write during the click, before the image requests finish.
            const data = svg.then(text => new Blob([text], { type: 'text/plain' }));
            try {
                await clipboard.write([new ClipboardItem({ 'text/plain': data })]);
                return true;
            } catch {
                // Surface any image error before trying a different copy method.
                await data;
            }
        }

        const text = await svg;
        if (clipboard?.writeText) {
            try {
                await clipboard.writeText(text);
                return true;
            } catch {
                // The browser may require another click after a long download.
            }
        }
        if (copyWithEvent(text)) return true;

        const result = await Swal.fire({
            title: 'ملف SVG جاهز',
            text: 'اضغط «نسخ الآن» لإكمال النسخ إلى الحافظة.',
            confirmButtonText: 'نسخ الآن',
            showDenyButton: true, denyButtonText: 'تنزيل SVG',
            showCancelButton: true, cancelButtonText: 'إلغاء',
            heightAuto: false,
            preConfirm: () => {
                if (copyWithEvent(text)) return true;
                Swal.showValidationMessage('تعذّر النسخ. يمكنك تنزيل الملف وفتحه في Illustrator.');
                return false;
            },
        });
        if (result.isDenied) downloadSvg(text, filename);
        return result.isConfirmed;
    }

    function downloadSvg(text, filename) {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([text], { type: 'image/svg+xml;charset=utf-8' }));
        link.download = filename;
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 30000);
    }

    actions.forEach(button => {
        const original = button.innerHTML;
        const download = button.classList.contains('js-download-internal-images-svg-btn');
        const decoration = button.classList.contains('js-copy-decoration-svg-btn');
        const filename = (decoration ? 'Decoration' : 'InternalImages') + '_Order_' + orderId + '.svg';
        let resetTimer;
        button.addEventListener('click', async () => {
            clearTimeout(resetTimer);
            actions.forEach(action => { action.disabled = true; });
            button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> جاري التجهيز...';
            const svg = decoration ? loadDecorationSvg() : buildImagesSvg((current, total) => {
                button.innerHTML = `<i class="fas fa-spinner fa-spin me-1"></i> ${current} / ${total}`;
            });
            try {
                if (download) {
                    downloadSvg(await svg, filename);
                } else if (!await copySvg(svg, filename)) {
                    button.innerHTML = original;
                    return;
                }
                button.innerHTML = '<i class="fas fa-check me-1"></i>' + (download ? ' تم التنزيل' : ' تم نسخ SVG!');
            } catch (error) {
                Swal.fire({ icon: 'error', text: error.message, confirmButtonText: 'حسنًا', heightAuto: false });
                button.innerHTML = original;
            } finally {
                actions.forEach(action => { action.disabled = false; });
                resetTimer = setTimeout(() => { button.innerHTML = original; }, 3500);
            }
        });
    });
})();
