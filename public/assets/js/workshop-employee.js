(() => {
    const desk = document.querySelector('.ws-employee');
    if (!desk) return;

    const font = desk.querySelector('.job-font');
    if (font) {
        const key = 'workshop.fontSize.' + font.dataset.employee;
        const up = font.querySelector('[data-size="up"]');
        const down = font.querySelector('[data-size="down"]');
        const reset = font.querySelector('[data-size="reset"]');
        const status = font.querySelector('[role="status"]');
        const min = 90, max = 160, step = 10;
        let size = 100;

        function applySize(value, save = false) {
            size = Math.min(max, Math.max(min, value));
            desk.style.setProperty('--job-scale', size / 100);
            desk.classList.toggle('job-large', size >= 120);
            reset.textContent = size + '%';
            up.disabled = size === max;
            down.disabled = size === min;
            if (save) {
                status.textContent = 'حجم الخط ' + size + '%';
                try { localStorage.setItem(key, String(size)); } catch { /* Storage may be disabled. */ }
            }
        }

        let saved;
        try { saved = Number(localStorage.getItem(key)); } catch { /* Use the default size. */ }
        applySize(saved >= min && saved <= max && saved % step === 0 ? saved : 100);
        up.addEventListener('click', () => applySize(size + step, true));
        down.addEventListener('click', () => applySize(size - step, true));
        reset.addEventListener('click', () => applySize(100, true));
        font.hidden = false;
    }

    const filters = desk.querySelector('.job-filters');
    filters?.addEventListener('change', event => {
        if (event.target.name === 'product') filters.elements.category.value = '';
        filters.requestSubmit();
    });
    // Re-fetch the queue when the browser restores a page from before a completion.
    window.addEventListener('pageshow', event => {
        if (event.persisted) location.reload();
    });

    const tabs = [...desk.querySelectorAll('.job-tabs a')];
    function showPanel(hash) {
        const active = tabs.find(tab => tab.hash === hash) || tabs[0];
        for (const tab of tabs) {
            desk.querySelector(tab.hash).hidden = tab !== active;
            if (tab === active) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        }
    }

    for (const tab of tabs) {
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            history.replaceState(null, '', tab.hash);
            showPanel(tab.hash);
        });
    }
    window.addEventListener('hashchange', () => showPanel(location.hash));
    showPanel(location.hash);

    for (const link of desk.querySelectorAll('.od-photo')) {
        const image = link.querySelector('img');
        const unavailable = () => {
            link.hidden = true;
            link.nextElementSibling.hidden = false;
        };
        image.addEventListener('error', unavailable);
        if (image.complete && !image.naturalWidth) unavailable();
    }

    // Keep the native expandable forms and image links usable without dialog support.
    const dialog = desk.querySelector('.job-dialog');
    if (!dialog?.showModal) return;
    const title = dialog.querySelector('h2');
    const body = dialog.querySelector('[data-job-body]');
    let source;
    dialog.querySelector('[data-dismiss-job]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (source) source.append(body.firstElementChild);
        source = null;
        body.replaceChildren();
    });

    desk.addEventListener('click', event => {
        const trigger = event.target.closest('.job-action > summary, .job-product .od-photo');
        if (!trigger || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (trigger.matches('summary')) {
            source = trigger.parentElement;
            title.textContent = trigger.textContent.trim();
            body.replaceChildren(source.querySelector('form'));
        } else {
            const image = trigger.querySelector('img').cloneNode();
            title.textContent = image.alt;
            body.replaceChildren(image);
        }
        dialog.showModal();
    });
})();
