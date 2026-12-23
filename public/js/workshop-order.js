(() => {
    const places = document.getElementById('delivery-target');
    const form = places.form;
    const code = form.elements.code;
    const feedback = document.getElementById('code-feedback');
    const group = document.getElementById('group-address');
    const campusAddress = document.getElementById('campus-address');
    const fields = [...form.querySelectorAll('[data-place=home] select')];
    const paths = ['governorates', 'cities', 'areas'];
    const original = fields.map(field => field.dataset.old);
    let version = 0;
    async function load(level, restore = false) {
        const current = ++version;
        for (const field of fields.slice(level)) field.replaceChildren(new Option('اختر', ''));
        if (level && !fields[level - 1].value) return;
        const field = fields[level];
        try {
            const response = await fetch('/api/v1/locations/' + paths[level] + (level ? '/' + fields[level - 1].value : ''));
            const { data } = await response.json();
            if (current !== version) return;
            for (const item of data) field.add(new Option(item.name_ar || item.name_en, item.id));
            if (restore && original[level]) {
                field.value = original[level];
                if (level < 2) load(level + 1, true);
            }
        } catch {
            if (current === version) field.replaceChildren(new Option('تعذّر التحميل، حدّث الصفحة',''));
        }
    }
    function showCampusAddress(select) {
        const address = select.selectedOptions[0]?.dataset.address;
        campusAddress.hidden = !select.value;
        campusAddress.classList.toggle('warn', !address);
        campusAddress.textContent = address
            ? 'عنوان التوصيل · ' + address
            : 'يمكن حفظ الطلب، ويلزم ربط العنوان بشركة التوصيل قبل إصدار البوليصة.';
    }

    function showDestination() {
        const grouped = !!discount?.is_group;
        const target = grouped ? 'group' : places.querySelector('input:checked').value;
        places.hidden = places.disabled = grouped;
        group.hidden = group.querySelector('input').disabled = !grouped;
        group.querySelector('div').textContent = discount?.group_address || '';
        group.dataset.phone = discount?.group_phone || '';
        campusAddress.hidden = true;
        for (const panel of form.querySelectorAll('[data-place]')) {
            panel.hidden = panel.dataset.place !== target;
            for (const field of panel.querySelectorAll('input,select')) field.disabled = panel.hidden;
            if (!panel.hidden && panel.classList.contains('ws-campus')) showCampusAddress(panel.querySelector('select'));
        }
        if (target === 'home' && !fields[0].length) load(0, true);
        form.dispatchEvent(new Event('destinationchange'));
    }

    fields[0].onchange = () => load(1);
    fields[1].onchange = () => load(2);
    places.addEventListener('change', showDestination);
    for (const select of form.querySelectorAll('.ws-campus select')) {
        if (select.classList.contains('select2-hidden-accessible')) {
            $(select).on('change.sash', () => showCampusAddress(select));
            select.labels[0].addEventListener('click', event => {
                event.preventDefault();
                $(select).select2('open');
            });
        } else {
            select.addEventListener('change', () => showCampusAddress(select));
        }
    }

    const lines = document.getElementById('lines');
    const money = cents => (cents / 100).toFixed(2) + ' د.أ';
    let discount = null;

    function priceLine(row) {
        const product = row.querySelector('[data-field=product_id]');
        const prices = row.querySelector('[data-prices]');
        const hint = row.querySelector('[data-placement-hint]');
        prices.hidden = !product.value;
        hint.hidden = true;
        if (!product.value) return 0;

        const rates = document.getElementById('spec-' + product.value).dataset;
        const base = Number(rates.price);
        let extras = 0;
        for (const option of row.querySelectorAll('[data-field=options] option:checked')) {
            extras += Number(option.dataset.delta || 0);
        }
        const placements = [...row.querySelectorAll('[data-placement]:enabled')];
        if (placements.length && Number(rates.extra)) {
            const used = placements.filter(input => input.value.trim()).length;
            extras += Math.max(0, used - 1) * Number(rates.extra);
            hint.textContent = 'أول مكان تطريز مجاني، وكل مكان إضافي ' + money(Number(rates.extra)) + ' للقطعة.';
            hint.hidden = false;
        }
        const unit = base + extras;
        const missing = rates.price === '' || unit < 0;
        product.setCustomValidity(missing ? 'راجع سعر المنتج في لوحة المنتجات.' : '');
        const quantity = row.querySelector('[data-field=quantity]');
        const amount = missing || !quantity.validity.valid ? null : unit * Number(quantity.value);
        prices.querySelector('[data-unit-price]').textContent = rates.price === '' ? 'السعر غير متوفر' : money(base);
        prices.querySelector('[data-extras-price]').textContent = money(extras);
        prices.querySelector('[data-final-price]').textContent = missing ? '—' : money(unit);
        prices.querySelector('[data-quantity-total]').hidden = Number(quantity.value) === 1;
        prices.querySelector('[data-line-price]').textContent = amount === null ? '—' : money(amount);
        return amount;
    }

    function refreshPrices() {
        const amounts = [...lines.children].map(priceLine);
        const subtotal = amounts.reduce((sum, amount) => sum + amount, 0);
        const complete = !amounts.includes(null);
        const verified = !code.value.trim() || discount !== null;
        const value = discount?.discount_value ?? 0;
        const percentage = discount?.discount_type === 'percentage';
        // Round the final amount to cents, as in OrderPricingService.
        let total = subtotal;
        if (percentage) {
            const basisPoints = Math.min(10000, Math.round(value * 100));
            total = Math.round(subtotal * (10000 - basisPoints) / 10000);
        } else if (discount?.discount_type === 'byJd') {
            total = Math.max(0, subtotal - Math.round(value * 100));
        }
        document.getElementById('order-subtotal').textContent = complete ? money(subtotal) : '—';
        document.getElementById('discount-label').textContent = percentage ? 'الخصم (' + value + '%)' : 'الخصم';
        document.getElementById('order-discount').textContent = complete && verified ? money(subtotal - total) : '—';
        document.getElementById('order-total').textContent = complete && verified ? money(total) : '—';
        form.elements.expected_cents.value = complete && verified ? total : '';
        const {agreed, deposit, deposit_paid: paid} = form.elements;
        const quoted = agreed.value ? Math.round(agreed.valueAsNumber * 100) : total;
        const advance = Math.round(Number(deposit.value) * 100);
        const valid = complete && (verified || agreed.value !== '');
        const error = paid.value === '1' && !advance ? 'أدخل قيمة العربون المدفوع.'
            : valid && advance > quoted ? 'العربون أكبر من السعر.' : '';
        deposit.setCustomValidity(error);
        document.getElementById('price-note').textContent = error || (agreed.value && quoted !== total && verified
            ? 'سيُعتمد السعر المكتوب بدل حساب النظام. الفرق ' + money(quoted - total)
            : paid.value === '1' ? 'سيُثبّت السعر ويُخصم العربون من التحصيل.' : '');
        document.getElementById('order-due').textContent = valid && !error
            ? money(quoted - (paid.value === '1' ? advance : 0)) : '—';
    }

    for (const field of ['agreed','deposit','deposit_paid']) {
        form.elements[field].addEventListener('input', refreshPrices);
        form.elements[field].addEventListener('change', refreshPrices);
    }
    lines.addEventListener('lineschange', refreshPrices);
    lines.addEventListener('change', event => {
        if (event.target.matches('[data-field=options]')) refreshPrices();
    });
    lines.addEventListener('input', event => {
        if (event.target.matches('[data-placement]')) refreshPrices();
    });

    let timer;
    let request;

    function showDiscount(data, message, error = false) {
        discount = data;
        feedback.textContent = message;
        feedback.hidden = !message;
        feedback.classList.toggle('warn', error);
        code.setCustomValidity(data || !code.value.trim() ? '' : message);
        showDestination();
        refreshPrices();
    }

    async function verify(value) {
        request = new AbortController();
        const {signal} = request;
        try {
            const query = new URLSearchParams({code: value});
            if (code.dataset.members) query.set('members', code.dataset.members);
            if (code.dataset.order) query.set('order', code.dataset.order);
            const response = await fetch(code.dataset.url + '?' + query, {
                headers: {Accept: 'application/json'}, signal,
            });
            const data = await response.json();
            if (signal.aborted || code.value.trim() !== value) return;
            if (!response.ok) {
                showDiscount(null, data.errors?.code?.[0] || data.errors?.workshop?.[0] || 'تحقق من كود الخصم.', true);
                return;
            }
            showDiscount(data, data.is_group
                ? 'التوصيل إلى عنوان المجموعة. الخصم محسوب مع هذا الطلب وقد يتغيّر قبل اعتماد الدفعة.'
                : 'تم تطبيق كود الخصم.');
        } catch {
            if (!signal.aborted) showDiscount(null, 'تعذّر التحقق من الكود. أعد المحاولة أو امسح الكود.', true);
        }
    }

    function updateCode() {
        clearTimeout(timer);
        request?.abort();
        const value = code.value.trim();
        showDiscount(null, value ? 'جارٍ التحقق من الكود…' : '');
        if (value) timer = setTimeout(() => verify(value), 250);
    }
    form.addEventListener('messageaddress', async ({detail}) => {
        const {lines: address, warn, normalize} = detail;
        // Discard pending lookups and selections belonging to the previous message.
        version++;
        original.fill('');
        for (const field of fields) field.replaceChildren();
        form.elements.address.value = '';
        for (const select of form.querySelectorAll('.ws-campus select')) {
            select.value = '';
            if (window.jQuery) $(select).trigger('change.select2');
        }
        const text = address.join('، ');
        const value = normalize(text);
        const areaName = name => normalize(name).replace(/^ال/, '');
        const words = value.split(/[،,\s]+/);
        const campuses = [...form.querySelectorAll('.ws-campus select option[value]:not([value=""])')]
            .filter(o => value.includes(normalize(o.textContent)) && /جامعه|كليه/.test(value));
        function target(key) {
            places.querySelector('[value="' + key + '"]').checked = true;
            showDestination();
        }
        if (campuses.length === 1) {
            const select = campuses[0].parentNode;
            target(select.closest('[data-place]').dataset.place);
            select.value = campuses[0].value;
            if (window.jQuery) $(select).trigger('change');
            showCampusAddress(select);
            form.dispatchEvent(new Event('destinationchange'));
            return;
        }
        form.elements.address.value = text;
        if (!text) return target('home');
        places.querySelector('[value="home"]').checked = true;
        for (let i = 0; i < fields.length; i++) {
            const before = version;
            const loading = load(i);
            if (!i) showDestination();
            await loading;
            if (version !== before + 1) return;
            const possible = [...fields[i].options].filter(o => o.value && words.some(w =>
                areaName(o.text) === areaName(w) || (w.startsWith('ل') && areaName(o.text) === w.slice(1))));
            if (possible.length !== 1) {
                if (!discount?.is_group) warn('راجع مطابقة العنوان مع دليل التوصيل · ' + text);
                return;
            }
            fields[i].value = possible[0].value;
        }
    });
    code.addEventListener('input', updateCode);
    code.addEventListener('focus', () => {
        if (feedback.classList.contains('warn')) updateCode();
    });
    if (code.value.trim()) updateCode();
    else {
        showDestination();
        refreshPrices();
    }
})();
