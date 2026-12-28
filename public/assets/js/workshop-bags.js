(() => {
    for (const form of document.querySelectorAll('.cut-row')) {
        const quantity = form.elements.quantity;
        const label = form.querySelector('.cut-spec b').textContent;
        form.addEventListener('submit', () => {
            const done = quantity.valueAsNumber;
            const remaining = Number(quantity.max) - done;
            form.dataset.confirm = `تسجيل قص ${done} من أصل ${quantity.max} قطعة من «${label}»؟ `
                + (remaining ? `سيتبقّى ${remaining} قطعة.` : 'ستكتمل الكمية المطلوبة.');
        });
    }

    for (const form of document.querySelectorAll('.bag-selection')) {
        const boxes = [...form.querySelectorAll('[name="jobs[]"]')];
        const all = form.querySelector('[data-all]');
        const filter = form.querySelector('[data-filter]');
        const normalize = text => text.toLowerCase().replace(/[إأآ]/g, 'ا').replace(/[ـً-ٰٟ#]/gu, '')
            .replace(/[٠-٩]/g, c => String(c.charCodeAt(0) & 15)).trim();
        const update = () => {
            const visible = boxes.filter(box => !box.closest('.bag-job').hidden);
            const ready = visible.filter(box => !box.disabled);
            const selected = ready.filter(box => box.checked);
            form.querySelector('[data-empty]').hidden = visible.length > 0;
            all.disabled = ready.length === 0;
            all.checked = !all.disabled && selected.length === ready.length;
            all.indeterminate = selected.length > 0 && !all.checked;
            for (const box of boxes) {
                const amount = box.closest('.bag-job').querySelector('[data-run-amount]');
                if (amount) amount.disabled = !selected.includes(box);
            }
            const quantity = selected.reduce((sum, box) =>
                sum + Number(box.closest('.bag-job').querySelector('[data-run-amount]')?.value ?? box.dataset.quantity), 0);
            const picks = selected.reduce((sum, box) => sum + Number(box.dataset.pick), 0);
            const submit = form.querySelector('.bag-submit');
            const button = submit.querySelector('[type="submit"]');
            form.querySelector('[data-summary]').textContent = selected.length
                ? 'المحدد ' + selected.length + ' · ' + quantity + ' قطعة' + (picks ? ' · جاهز من المخزون ' + picks : '')
                : '';
            if (submit.hasAttribute('data-confirm')) {
                if (picks && picks === quantity) {
                    button.textContent = 'تجهيز الكيس وطباعة QR';
                    submit.dataset.confirm = 'تأكيد وضع ' + picks + ' قطعة جاهزة في الكيس وطباعة QR؟ لن تُحسب عمولة إضافية.';
                } else {
                    button.textContent = picks ? 'إنهاء المرحلة وتجهيز الكيس وطباعة QR' : 'إنهاء المحدد وتسليمه';
                    submit.dataset.confirm = picks
                        ? 'تأكيد تسليم ' + quantity + ' قطعة؟ منها ' + picks + ' جاهزة من المخزون. ستُحسب العمولة على ' + (quantity - picks) + ' قطعة فقط.'
                        : 'تأكيد إنهاء الشغل المحدد وتسجيل الإنجاز والعمولة؟';
                }
            }
            button.disabled = !selected.length;
        };
        // Hidden orders must never be included in a handoff.
        filter?.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        filter?.addEventListener('input', () => {
            const query = normalize(filter.value);
            for (const box of boxes) {
                const job = box.closest('.bag-job');
                job.hidden = !normalize(job.dataset.search).includes(query);
                box.disabled = job.hidden || box.hasAttribute('data-waiting');
                if (job.hidden) box.checked = false;
            }
            update();
        });
        all.addEventListener('change', () => boxes.forEach(box => { box.checked = !box.disabled && all.checked; }));
        form.addEventListener('change', update);
        form.addEventListener('input', update);
        window.addEventListener('pageshow', update);
        update();
    }

    const form = document.getElementById('bag-scan');
    if (!form || !window.jsQR) return;
    const section = form.closest('section');
    const video = section.querySelector('video');
    const camera = section.querySelector('[data-camera]');
    const photo = section.querySelector('[data-photo]');
    const file = section.querySelector('[data-image]');
    const message = section.querySelector('[data-message]');
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', {willReadFrequently: true});
    let stream, timer, sent = false;
    const say = text => {
        message.textContent = text;
        message.hidden = !text;
    };
    const stop = () => {
        clearTimeout(timer);
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        video.srcObject = null;
        video.hidden = true;
        camera.textContent = 'مسح الكود';
    };
    const decode = (source, width, height) => {
        if (!width || !height || sent) return false;
        const scale = Math.min(1, 1200 / Math.max(width, height));
        canvas.width = Math.round(width * scale);
        canvas.height = Math.round(height * scale);
        context.drawImage(source, 0, 0, canvas.width, canvas.height);
        const image = context.getImageData(0, 0, canvas.width, canvas.height);
        const code = jsQR(image.data, image.width, image.height, {inversionAttempts: 'dontInvert'})?.data;
        if (!/^BB-[A-Z0-9]{20}$/.test(code)) return false;
        stop();
        form.elements.code.value = code;
        form.requestSubmit();
        return true;
    };
    const scan = () => {
        if (stream && !decode(video, video.videoWidth, video.videoHeight)) timer = setTimeout(scan, 200);
    };
    camera.hidden = !navigator.mediaDevices?.getUserMedia;
    camera.addEventListener('click', async () => {
        if (stream) return stop();
        camera.disabled = true;
        say('');
        try {
            stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}});
            video.srcObject = stream;
            video.hidden = false;
            await video.play();
            camera.textContent = 'إيقاف الكاميرا';
            scan();
        } catch {
            stop();
            say('تعذّر تشغيل الكاميرا. اختر صورة للكود أو أدخله يدويًا.');
        } finally {
            camera.disabled = false;
        }
    });
    photo.hidden = false;
    photo.addEventListener('click', () => { stop(); file.click(); });
    file.addEventListener('change', async () => {
        const image = file.files[0];
        if (!image) return;
        file.value = '';
        const url = URL.createObjectURL(image);
        try {
            const img = new Image();
            img.src = url;
            await img.decode();
            if (!decode(img, img.naturalWidth, img.naturalHeight)) say('لم يظهر كود كيس صالح. قرّب الصورة أو أدخل الكود يدويًا.');
        } catch {
            say('تعذّرت قراءة الصورة. جرّب صورة أوضح.');
        } finally {
            URL.revokeObjectURL(url);
        }
    });
    form.addEventListener('submit', () => { sent = true; stop(); });
    window.addEventListener('pagehide', stop);
    window.addEventListener('pageshow', () => { sent = false; });
})();
