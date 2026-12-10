(() => {
    const form = document.querySelector('[data-discount-preview-url]');
    const code = form?.elements.namedItem('discount_code_id');
    if (!code || code.disabled) return;

    const originalCode = form.elements.namedItem('original_discount_code_id').value;
    const basePrice = form.elements.namedItem('final_price');
    const discountedPrice = form.elements.namedItem('final_price_with_discount');
    const submit = form.querySelector('button[type="submit"]');
    const fields = form.querySelector('fieldset');
    const hint = form.querySelector('[data-discount-price-hint]');
    const error = form.querySelector('[data-discount-error]');
    const review = form.querySelector('[data-discount-review]');
    const saveLabel = submit.textContent.trim();
    let confirmation = null;

    const money = new Intl.NumberFormat('ar-JO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const formatPrice = price => money.format(price) + ' د.أ';

    function resetReview() {
        confirmation = null;
        review.classList.add('d-none');
        error.classList.add('d-none');
        submit.textContent = saveLabel;
    }

    function showReview(result) {
        const prices = review.querySelector('[data-discount-review-price]');
        prices.textContent = 'سعر هذا الطلب من ' + formatPrice(result.price_before) + ' إلى ' + formatPrice(result.price_after);

        const groups = review.querySelector('[data-discount-review-groups]');
        groups.replaceChildren(...result.groups.map(group => {
            const item = document.createElement('li');
            item.textContent = (group.joining ? 'الانضمام إلى ' : 'المغادرة من ') + group.name
                + ' · عدد الطلبات من ' + group.count_before + ' إلى ' + group.count_after
                + ' · خصم الشريحة من ' + formatPrice(group.discount_before) + ' إلى ' + formatPrice(group.discount_after)
                + ' · طلبات أخرى يتغيّر سعرها: ' + group.other_prices_changed;
            return item;
        }));

        review.querySelector('[data-discount-review-delivery]').textContent =
            'توصيل الطلب الحالي · ' + (result.order_delivery || 'البيانات غير مكتملة');
        review.querySelector('[data-discount-review-group-delivery]').textContent =
            result.group_delivery === null ? '' : 'توصيل المجموعة الجديدة · ' + (result.group_delivery || 'البيانات غير مكتملة');

        confirmation = result.confirmation;
        submit.textContent = 'تأكيد وحفظ التعديلات';
        review.classList.remove('d-none');
        review.focus();
    }

    async function request(url, method, data) {
        const response = await fetch(url, {
            method,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) {
            const message = Object.values(result?.errors ?? {}).flat()[0] || result?.message;
            throw new Error(message || 'تعذّر حفظ التعديل. حاول مرة أخرى.');
        }
        return result;
    }

    form.addEventListener('input', resetReview);
    code.addEventListener('change', () => {
        resetReview();
        const changingCode = code.value !== originalCode;
        basePrice.readOnly = changingCode;
        discountedPrice.readOnly = changingCode;
        hint.classList.toggle('d-none', !changingCode);
    });

    form.addEventListener('submit', async event => {
        if (code.value === originalCode) return;
        event.preventDefault();
        if (submit.disabled) return;

        const data = Object.fromEntries(new FormData(form));
        delete data._method;
        fields.disabled = true;
        submit.disabled = true;
        error.classList.add('d-none');

        try {
            if (!confirmation) {
                const result = await request(form.dataset.discountPreviewUrl, 'POST', data);
                if (result.confirmation) {
                    showReview(result);
                    return;
                }
            }

            await request(form.action, 'PUT', { ...data, discount_confirmation: confirmation });
            window.location.reload();
        } catch (failure) {
            resetReview();
            error.textContent = failure.message;
            error.classList.remove('d-none');
        } finally {
            fields.disabled = false;
            submit.disabled = false;
        }
    });
})();
