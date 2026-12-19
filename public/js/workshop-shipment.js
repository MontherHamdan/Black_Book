(() => {
    const modal = document.getElementById('wsShipmentModal');
    const field = selector => modal.querySelector(selector);
    const body = field('.modal-body');
    const content = field('[data-shipment-content]');
    const status = field('[data-shipment-status]');
    const total = field('.ws-shipment-total');
    const money = cents => (cents / 100).toFixed(2) + ' د.أ';
    let pending;

    function showShipment(shipment) {
        field('[data-shipment-code]').textContent = shipment.code;
        field('[data-shipment-count]').textContent = 'عدد الطلبات ' + shipment.orders.length;
        // Some campuses have the same name as their delivery area.
        const parts = shipment.address.split('، ');
        field('[data-shipment-address]').textContent = [...new Set(parts)].join('، ');
        const rows = document.createDocumentFragment();
        const template = field('template').content;
        for (const order of shipment.orders) {
            const row = template.cloneNode(true);
            const link = row.querySelector('a');
            link.href = order.url;
            link.textContent = '#' + order.id;
            row.querySelector('bdi').textContent = order.name;
            row.querySelector('td:last-child').textContent = money(order.amount_cents);
            rows.append(row);
        }
        field('tbody').replaceChildren(rows);
        total.querySelector('strong').textContent = money(shipment.total_cents);
        total.hidden = content.hidden = false;
        status.textContent = '';
        body.scrollTop = 0;
    }

    modal.addEventListener('show.bs.modal', async event => {
        pending?.abort();
        pending = new AbortController();
        const { signal } = pending;
        const { shipmentId, shipmentUrl } = event.relatedTarget.dataset;
        field('[data-shipment-number]').textContent = '#' + shipmentId;
        total.hidden = content.hidden = true;
        status.textContent = 'جاري تحميل طلبات الدفعة…';
        try {
            const response = await fetch(shipmentUrl, { headers: { Accept: 'application/json' }, signal });
            if (!response.ok) throw new Error();
            const shipment = await response.json();
            if (!signal.aborted) showShipment(shipment);
        } catch {
            if (!signal.aborted) status.textContent = 'تعذّر تحميل طلبات الدفعة. أغلق النافذة وحاول مرة ثانية.';
        }
    });

    modal.addEventListener('hide.bs.modal', () => pending?.abort());
})();
