(() => {
    const dialog = document.getElementById('employee-switch');
    const input = dialog.querySelector('input[type=search]');
    const status = dialog.querySelector('[role=status]');
    const list = dialog.querySelector('.employee-list');
    const template = dialog.querySelector('template');
    let request;

    function filter() {
        const search = input.value.trim().toLowerCase();
        let count = 0;
        for (const row of list.children) {
            row.hidden = !row.textContent.toLowerCase().includes(search);
            if (!row.hidden) count++;
        }
        status.textContent = count ? '' : dialog.dataset.empty;
    }

    async function open() {
        input.value = '';
        list.replaceChildren();
        status.textContent = dialog.dataset.loading;
        dialog.showModal();
        request = new AbortController();
        const {signal} = request;
        try {
            const response = await fetch(list.closest('form').action, {
                headers: {Accept: 'application/json'}, cache: 'no-store', signal,
            });
            if (!response.ok) throw new Error();
            const employees = await response.json();
            if (signal.aborted) return;
            for (const employee of employees) {
                const row = template.content.firstElementChild.cloneNode(true);
                row.value = employee.id;
                row.disabled = row.value === dialog.dataset.current;
                row.querySelector('strong').textContent = employee.name;
                row.querySelector('bdi').textContent = employee.email;
                row.querySelector('small').textContent = employee.departments;
                list.append(row);
            }
            filter();
        } catch {
            if (!signal.aborted) status.textContent = dialog.dataset.error;
        }
    }

    input.addEventListener('input', () => {
        if (list.childElementCount) filter();
    });
    document.querySelectorAll('[data-switch-employee]').forEach(button => button.addEventListener('click', open));
    dialog.querySelector('.btn-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => request.abort());
})();
