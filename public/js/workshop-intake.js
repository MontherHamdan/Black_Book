(() => {
    const el = id => document.getElementById(id);
    const form = document.querySelector('.ws-new-order');
    const text = el('order-text'), lines = el('lines'), feedback = el('parse-state');
    const confirmButton = el('confirm-member'), submit = el('save-order');
    const total = el('set-total'), name = el('set-name');
    const tabs = el('member-tabs'), overview = el('set-overview'), saveSet = el('save-set');
    const memberFields = ['customer','phone','second_phone','agreed','deposit','deposit_paid'];
    const code = form.elements.code;
    const money = n => (n / 100).toFixed(2);
    const cents = v => Math.round(Number(v) * 100);
    const options = select => [...(select?.options || [])].filter(o => o.value)
        .map(o => ({id:o.value, name:o.textContent.split(' (')[0].trim()}));
    const catalog = options(lines.querySelector('[data-field=product_id]')).map(p => {
        const template = el('spec-' + p.id);
        const fields = type => [...template.content.querySelectorAll('[data-field=' + type + ']')].map(f =>
            ({name:f.dataset.label, id:f.dataset.key, required:f.required, values:options(f)}));
        return {...p, kind:template.dataset.kind, colors:options(template.content.querySelector('[data-field=color]')),
            options:fields('options'), answers:fields('answers')};
    });
    let draft, current = -1, switching = false, saving = false;
    let edited = !!(form.elements.customer.value || form.elements.phone.value || lines.querySelector('[data-field=product_id]').value);
    const grouped = () => draft?.members.length > 1;
    const active = () => draft.members[current];

    function warnings() {
        const list = el('parse-warnings');
        list.replaceChildren();
        const messages = [...new Set([...draft.warnings, ...(active()?.warnings || [])])];
        if (draft.addressWarning && el('group-address').hidden && !form.elements.area_id.disabled && !form.elements.area_id.value) {
            messages.push(draft.addressWarning);
        }
        list.hidden = !messages.length;
        if (!messages.length) return;
        const heading = document.createElement('b');
        heading.textContent = 'للمراجعة قبل الحفظ';
        list.append(heading);
        for (const message of messages) {
            const row = document.createElement('div');
            row.textContent = message;
            list.append(row);
        }
    }

    function remember() {
        const member = active();
        if (!member) return;
        for (const key of memberFields) member[key] = form.elements[key].value;
        // Keep the actual nodes, including selected images and manual corrections.
        member.rows = [...lines.children];
    }

    function showDelivery() {
        if (!grouped() || current !== -1) return;
        const phone = el('set-phone'), address = el('set-address'), group = el('group-address');
        phone.replaceChildren();
        if (!group.hidden) {
            phone.textContent = group.dataset.phone || 'لدى مسؤول المجموعة';
            address.textContent = group.querySelector('div').textContent;
            return;
        }
        const numbers = new Set(draft.members.flatMap(m => [m.phone, m.second_phone]).filter(Boolean));
        for (const value of numbers) {
            const number = document.createElement('bdi');
            number.dir = 'ltr';
            number.textContent = value;
            phone.append(number);
        }
        if (!numbers.size) phone.textContent = 'غير محدد';
        const destination = form.querySelector('[data-place]:not([hidden])');
        const selected = [...destination.querySelectorAll('select')].filter(s => s.value).map(s => s.selectedOptions[0]);
        const details = destination.dataset.place === 'home'
            ? form.elements.address.value.trim() : selected[0]?.dataset.address || '';
        // A pasted address often already contains the matching directory labels.
        const words = text => ' ' + WorkshopMessage.norm(text).replace(/[،,\s-]+/g, ' ') + ' ';
        const full = words(details);
        const parts = selected.map(option => option.textContent.trim()).filter(part => !full.includes(words(part)));
        if (details) parts.push(details);
        address.textContent = [...new Set(parts)].join('، ') || 'غير محدد';
    }
    form.addEventListener('destinationchange', () => {
        if (!draft) return;
        showDelivery();
        warnings();
    });
    form.elements.area_id.addEventListener('change', () => { if (draft) warnings(); });

    function createTabs() {
        tabs.replaceChildren();
        for (let index = -1; index < draft.members.length; index++) {
            const tab = document.createElement('button');
            tab.type = 'button';
            tab.id = index < 0 ? 'set-overview-tab' : 'member-tab-' + index;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', index < 0 ? overview.id : form.id);
            const icon = document.createElement('i');
            icon.setAttribute('aria-hidden', 'true');
            const label = document.createElement('span');
            if (index < 0) {
                icon.className = 'mdi mdi-clipboard-text-outline';
                label.textContent = 'الملخّص';
            }
            tab.append(icon, label);
            tab.onclick = () => {
                remember();
                show(index === current ? -1 : index, true);
            };
            tabs.append(tab);
        }
    }
    tabs.addEventListener('keydown', event => {
        const n = tabs.childElementCount;
        const step = getComputedStyle(tabs).direction === 'rtl' ? -1 : 1;
        const targets = {ArrowRight: current + 1 + step, ArrowLeft: current + 1 - step, Home: 0, End: n - 1};
        if (!Object.hasOwn(targets, event.key)) return;
        event.preventDefault();
        remember();
        show((targets[event.key] + n) % n - 1, true);
    });

    function progress() {
        if (!grouped()) return;
        let count = 0, sum = 0, deposits = 0, estimate = 0, missingPrice = false;
        draft.members.forEach((member, index) => {
            const tab = tabs.children[index + 1];
            const confirmed = !!member.confirmed;
            tab.classList.toggle('is-confirmed', confirmed);
            tab.firstElementChild.className = confirmed ? 'mdi mdi-check-circle' : 'mdi mdi-circle-outline';
            const label = tab.lastElementChild;
            const title = (index + 1) + ' · ' + (member.customer || 'طالب');
            label.textContent = title;
            if (member.confirmed) {
                count++;
                sum += member.price;
                deposits += cents(member.deposit || 0);
                const price = document.createElement('bdi');
                price.textContent = money(member.price) + ' د.أ';
                label.append(price);
            } else if (member.agreed === '') missingPrice = true;
            else estimate += cents(member.agreed);
            tab.setAttribute('aria-label', title + (confirmed ? '، مؤكّد، ' + money(member.price) + ' د.أ' : '، بانتظار التأكيد'));
        });
        const complete = count === draft.members.length;
        el('set-progress').textContent = 'تم تأكيد ' + count + ' من ' + draft.members.length;
        total.placeholder = missingPrice ? 'يتحدّد بعد التأكيد' : money(sum + estimate);
        const quoted = total.value !== '';
        const amount = quoted ? cents(total.value) : sum;
        const difference = sum - amount;
        const warning = el('set-difference');
        const belowDeposits = complete && amount < deposits;
        const depositError = 'السعر الإجمالي أقل من مجموع العربون المسجّل (' + money(deposits) + ' د.أ). راجع السعر أو العربون.';
        total.setCustomValidity(belowDeposits ? depositError : '');
        const invalid = !total.validity.valid;
        total.setAttribute('aria-invalid', String(complete && invalid));
        warning.hidden = !complete || (!invalid && !difference);
        if (complete && invalid) {
            warning.textContent = belowDeposits ? depositError : 'أدخل سعرًا إجماليًا صحيحًا حتى منزلتين عشريتين.';
        } else if (complete && difference) {
            warning.textContent = 'مجموع الطلبات ' + money(sum) + ' د.أ. السعر المكتوب '
                + (difference > 0 ? 'أقل' : 'أعلى') + ' بـ ' + money(Math.abs(difference))
                + ' د.أ. عند الاعتماد يُوزَّع مبلغ ' + money(amount) + ' د.أ على الطلبات بنسبة أسعارها مع مراعاة العربون.';
        }
        saveSet.querySelector('span').textContent = saving ? 'جارٍ إنشاء الطلب الرئيسي…'
            : quoted && !invalid ? 'اعتماد ' + money(amount) + ' د.أ وإنشاء الطلب الرئيسي'
            : 'تأكيد الطلبات وإنشاء الطلب الرئيسي';
        confirmButton.textContent = active()?.confirmed ? 'تم تأكيد هذا الطلب ✓' : 'تأكيد طلب الطالب ' + (current + 1);
        confirmButton.disabled = saving || !active() || !!active().confirmed;
        el('set-action').hidden = !complete || !!active();
        saveSet.disabled = saving || !complete || !total.validity.valid;
    }

    function show(index, focus = false) {
        switching = true;
        current = index;
        const member = active();
        overview.hidden = !!member;
        form.hidden = !member;
        if (grouped()) {
            [...tabs.children].forEach((tab, i) => {
                tab.tabIndex = i === index + 1 ? 0 : -1;
                tab.setAttribute('aria-selected', String(i === index + 1));
            });
            if (member) form.setAttribute('aria-labelledby', tabs.children[index + 1].id);
        }
        if (member) {
            for (const key of memberFields) form.elements[key].value = member[key] || '';
            lines.dispatchEvent(new CustomEvent('loadorder', {detail:member}));
        } else {
            lines.replaceChildren();
            showDelivery();
        }
        warnings();
        progress();
        switching = false;
        if (focus) tabs.children[index + 1].focus({preventScroll:true});
    }

    function invalidate(shared) {
        if (switching) return;
        edited = true;
        if (!grouped() || !active()) return;
        remember();
        for (const member of shared ? draft.members : [active()]) member.confirmed = null;
        progress();
    }
    for (const event of ['input','change']) {
        form.addEventListener(event, e => invalidate(!lines.contains(e.target) && !memberFields.includes(e.target.name)));
    }
    lines.addEventListener('lineschange', () => invalidate(false));
    window.jQuery?.(form).on('change.intake', '.ws-campus select', () => invalidate(true));
    // Parent-only fields are sent separately from each confirmed student.
    total.oninput = progress;

    function apply(next) {
        if (next.error) {
            feedback.textContent = next.error;
            return;
        }
        if ((edited || draft) && !window.confirm('استبدال البيانات الحالية بالمعلومات المستخرجة؟ ستُمسح تعديلاتك والصور المختارة.')) return;
        if (typeof SashSelect !== 'undefined' && window.jQuery?.fn.select2) {
            SashSelect.destroy(lines);
            draft?.members.forEach((member, index) => {
                if (index !== current) member.rows?.forEach(row => SashSelect.destroy(row));
            });
        }
        form.classList.add('ws-imported');
        draft = next;
        let count = 0;
        for (const member of draft.members) {
            member.lines = member.lines.map(line => {
                count += line.quantity;
                return WorkshopMessage.mapLine(line, catalog, member.warnings);
            });
        }
        feedback.textContent = draft.members.length + ' طلب · ' + count + ' قطعة · راجع البيانات ثم أكّد الحفظ';
        el('set-review').hidden = confirmButton.hidden = !grouped();
        submit.hidden = submit.disabled = grouped();
        if (grouped()) {
            createTabs();
            form.setAttribute('role', 'tabpanel');
        } else {
            form.removeAttribute('role');
            form.removeAttribute('aria-labelledby');
        }
        name.value = draft.name || draft.members[0].customer || 'مجموعة';
        total.value = draft.total;
        total.required = !!draft.total;
        show(grouped() ? -1 : 0);
        code.value = draft.code;
        code.dataset.members = draft.members.length;
        code.dispatchEvent(new Event('input'));
        form.dispatchEvent(new CustomEvent('messageaddress', {detail:{
            lines:draft.address, normalize:WorkshopMessage.norm, warn:message => {
                if (draft === next) { draft.addressWarning = message; warnings(); }
            }
        }}));
        edited = false;
    }
    text.addEventListener('input', e => {
        if (e.inputType === 'insertFromPaste' && !edited && !draft) apply(WorkshopMessage.parse(text.value));
        else feedback.textContent = 'اضغط تعبئة الطلب لتطبيق النص الحالي.';
    });
    el('parse-text').onclick = () => apply(WorkshopMessage.parse(text.value));
    el('clear-text').onclick = () => {
        text.value = '';
        feedback.textContent = 'تم مسح النص فقط. بقيت بيانات الطلب للتعديل.';
        text.focus();
    };
    confirmButton.onclick = () => {
        if (!grouped() || !active() || saving || !form.reportValidity()) return;
        remember();
        const member = active();
        member.confirmed = new FormData(form);
        member.price = member.agreed !== '' ? cents(member.agreed) : Number(member.confirmed.get('expected_cents'));
        const next = draft.members.findIndex(m => !m.confirmed);
        show(next, true);
        el('set-review').scrollIntoView({block:'start'});
    };

    form.addEventListener('submit', event => {
        if (grouped()) event.preventDefault();
    });
    saveSet.onclick = async () => {
        if (!grouped() || saving || saveSet.disabled || draft.members.some(m => !m.confirmed)) return;
        if (active()) { remember(); show(-1); }
        if (!name.reportValidity() || !total.reportValidity()) return;
        const data = new FormData();
        data.append('_token', form.elements._token.value);
        data.append('submission', form.elements.submission.value);
        data.append('name', name.value);
        data.append('total', total.value);
        if (total.value !== '') data.append('approve_total', '1');
        data.append('confirmed','1');
        draft.members.forEach((member,i) => {
            const prefix = 'members[' + i + ']';
            data.append(prefix + '[confirmed]', '1');
            for (const [key, value] of member.confirmed) {
                if (['_token','submission'].includes(key) || (value instanceof File && !value.name)) continue;
                data.append(prefix + key.replace(/^[^[]+/, k => '[' + k + ']'), value);
            }
        });
        // Detect input truncation before accepting a partial batch.
        data.append('member_count', String(draft.members.length));
        saving = true;
        progress();
        form.inert = el('ws-intake').inert = true;
        try {
            const response = await fetch(el('ws-intake').dataset.url, {method:'POST', body:data, headers:{Accept:'application/json'}});
            const result = await response.json();
            if (response.ok && result.url) { window.location.assign(result.url); return; }
            feedback.textContent = Object.values(result.errors || {}).flat().join(' · ') || 'تعذّر الحفظ. راجع البيانات.';
        } catch {
            feedback.textContent = 'تعذّر تأكيد الحفظ. تحقق من الاتصال وأعد المحاولة من الصفحة نفسها.';
        }
        saving = false;
        form.inert = el('ws-intake').inert = false;
        progress();
        feedback.scrollIntoView({block:'center'});
    };
})();
