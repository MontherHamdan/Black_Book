(() => {
    const dialog = document.getElementById('dist-split');
    if (!dialog?.showModal) return;

    const form = dialog.querySelector('form');
    const team = dialog.querySelector('[data-team]');
    const confirm = form.querySelector('[type="submit"]');
    const warning = dialog.querySelector('.dist-warning');
    const balance = dialog.querySelector('[data-balance]');
    let available = 0;
    let remaining = 0;

    function refresh() {
        let total = 0;
        let invalid = false;
        for (const field of team.querySelectorAll('input')) {
            const valid = /^\d*$/.test(field.value) && Number.isSafeInteger(Number(field.value));
            field.setAttribute('aria-invalid', String(!valid));
            if (!valid) invalid = true;
            else total += Number(field.value);
        }

        remaining = available - total;
        const over = !invalid && remaining < 0;
        dialog.querySelector('[data-total]').textContent = invalid ? '—' : total;
        balance.querySelector('[data-label]').textContent = over ? 'الزيادة عن المتاح' : 'المتبقي بدون توزيع';
        balance.querySelector('[data-left]').textContent = invalid ? '—' : Math.abs(remaining);
        balance.classList.toggle('is-complete', !invalid && remaining === 0);
        balance.classList.toggle('is-over', over);
        warning.hidden = !invalid && !over;
        warning.textContent = invalid ? 'اكتب عددًا صحيحًا من القطع أو اترك الخانة فارغة.'
            : over ? 'مجموع الحصص أكبر من المتاح. خفّض الكميات قبل التأكيد.' : '';
        confirm.disabled = invalid || over || total === 0;
        for (const button of team.querySelectorAll('[data-fill]')) {
            button.disabled = invalid || remaining <= 0;
        }
    }

    for (const button of document.querySelectorAll('button[data-distribute]')) {
        button.hidden = false;
        button.addEventListener('click', event => {
            event.preventDefault(); // Keep the individual task details collapsed.
            const data = button.dataset;
            available = Number(data.available);
            form.elements.stage_id.value = data.distribute;
            form.elements.variant.value = data.variant;
            form.elements.snapshot.value = data.snapshot;
            dialog.querySelector('[data-stage-name]').textContent = data.stage;
            dialog.querySelector('#dist-product').textContent = data.product;
            dialog.querySelector('[data-available]').textContent = available;
            dialog.querySelector('[data-fifo]').hidden = Number(data.personalized) === 0;
            const template = document.getElementById('dist-team-' + data.distribute);
            team.replaceChildren(template.content.cloneNode(true));
            refresh();
            dialog.showModal();
            team.parentElement.scrollTop = 0;
        });
    }

    team.addEventListener('input', ({ target }) => {
        target.value = target.value.trim()
            .replace(/[٠-٩]/g, digit => digit.charCodeAt(0) - 1632)
            .replace(/[۰-۹]/g, digit => digit.charCodeAt(0) - 1776)
            .replace(/^0+(?=\d)/, '');
        refresh();
        target.scrollIntoView({ block: 'nearest' });
    });

    team.addEventListener('click', event => {
        const fill = event.target.closest('[data-fill]');
        if (!fill) return;
        const field = fill.closest('.dist-person').querySelector('input');
        field.value = Number(field.value) + remaining;
        refresh();
    });

    for (const button of dialog.querySelectorAll('[data-close]')) {
        button.addEventListener('click', () => dialog.close());
    }

    form.addEventListener('submit', event => {
        refresh();
        if (confirm.disabled) event.preventDefault();
    });
})();
