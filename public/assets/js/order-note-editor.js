(() => {
    document.addEventListener('focusin', event => {
        const note = event.target;
        const form = note.form;
        if (!note.matches('textarea') || !form?.matches('[data-order-note-editor]')) return;

        const save = form.querySelector('button[type="submit"]');
        if (!save.hidden) return;
        save.hidden = false;
        form.querySelector('[role="status"]').hidden = true;
        requestAnimationFrame(() => {
            if (document.activeElement === note) {
                note.setSelectionRange(note.value.length, note.value.length);
                note.scrollTop = note.scrollHeight;
            }
        });
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('[data-order-note-editor]')) return;

        event.preventDefault();
        const note = form.querySelector('textarea');
        const save = form.querySelector('button[type="submit"]');
        const status = form.querySelector('[role="status"]');
        if (save.disabled) return;

        const body = new FormData(form);
        save.disabled = true;
        note.readOnly = true;
        status.hidden = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body,
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result) {
                throw new Error(result?.errors?.[note.name]?.[0] || result?.message || 'تعذّر حفظ الملاحظة.');
            }

            note.value = result[note.name] ?? '';
            form.elements.namedItem('version').value = result.version;
            if (note.name === 'decoration_note') {
                const copy = document.querySelector('[data-decoration-note-copy]');
                if (copy) {
                    const display = copy.querySelector('.note-box');
                    display.textContent = note.value;
                    display.removeAttribute('lang');
                    copy.hidden = !note.value;
                }
            }

            note.blur();
            save.hidden = true;
            status.classList.remove('text-danger');
            status.textContent = 'تم الحفظ';
            form.dispatchEvent(new CustomEvent('order-note-saved', { bubbles: true }));
        } catch (error) {
            status.classList.add('text-danger');
            status.textContent = error.message || 'تعذّر حفظ الملاحظة.';
        } finally {
            save.disabled = false;
            note.readOnly = false;
            status.hidden = false;
        }
    });
})();
