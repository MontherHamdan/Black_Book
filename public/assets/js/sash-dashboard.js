(() => {
    'use strict';
    const dashboard = document.querySelector('#sash-metrics');
    const refresh = document.querySelector('#dash-refresh');
    const recent = document.querySelector('#sash-recent');
    if (!dashboard || !refresh) return;

    const count = new Intl.NumberFormat('en-US');
    const amount = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const make = (tag, cls, text) => {
        const el = document.createElement(tag);
        el.className = cls;
        if (text !== undefined) el.textContent = text;
        return el;
    };

    function fitTicks() {
        const bars = dashboard.querySelector('.dash-bars');
        if (!bars) return;
        const ticks = bars.querySelectorAll('.dash-tick');
        const slots = Math.max(1, Math.min(8, Math.floor(bars.clientWidth / 44)));
        const stride = Math.ceil(ticks.length / slots);
        ticks.forEach((tick, i) => tick.classList.toggle('minor', i % stride !== 0));
    }

    function plot(metric) {
        const chart = dashboard.querySelector('.dash-plot');
        const points = JSON.parse(chart.dataset.points);
        const info = dashboard.querySelector('.dash-chart-info');
        const labels = dashboard.querySelectorAll('.dash-legend span');
        const peak = dashboard.querySelector('[data-peak="' + metric + '"]');
        const reset = () => info.replaceChildren(peak ? peak.content.cloneNode(true) : '');
        reset();
        dashboard.querySelectorAll('[data-metric]').forEach(btn => btn.setAttribute('aria-pressed', String(btn.dataset.metric === metric)));
        if (chart.querySelector('.dash-empty')) return;
        const format = v => metric === 'value' ? amount.format(v / 100) + ' ' + chart.dataset.money : count.format(v);
        const max = Math.max(1, ...points.flatMap(p => [p.current[metric], p.before[metric]]));
        const factor = Math.pow(10, Math.floor(Math.log10(max / 4)));
        const step = Math.max(1, Math.ceil(max / (4 * factor)) * factor);
        const axis = make('div', 'dash-axis');
        for (let i = 4; i >= 0; i--) axis.append(make('span', '', count.format(i * step / (metric === 'value' ? 100 : 1))));
        const bars = make('div', 'dash-bars');
        points.forEach(point => {
            const bar = make('button', 'dash-bar');
            bar.type = 'button';
            const summary = [point.date, format(point.current[metric]), point.prior, format(point.before[metric])];
            bar.setAttribute('aria-label', labels[0].textContent + ' ' + summary.slice(0, 2).join(' · ') + ', ' +
                labels[1].textContent + ' ' + summary.slice(2).join(' · '));
            for (const slot of ['before', 'current']) {
                const column = make('span', slot);
                column.style.height = (point[slot][metric] / (step * 4) * 100) + '%';
                bar.append(column);
            }
            const tick = make('bdi', 'dash-tick', point.date.split(' ')[0]);
            bar.append(tick);
            const highlight = () => {
                info.replaceChildren();
                for (const idx of [0, 1]) {
                    const entry = make('span', idx ? 'before' : 'current');
                    entry.append(make('bdi', '', summary[idx * 2]), make('strong', '', summary[idx * 2 + 1]));
                    info.append(entry);
                }
            };
            bar.addEventListener('pointerenter', highlight);
            bar.addEventListener('focus', highlight);
            bar.addEventListener('click', highlight);
            bars.append(bar);
        });
        bars.addEventListener('pointerleave', reset);
        bars.addEventListener('focusout', reset);
        chart.replaceChildren(axis, bars);
        fitTicks();
    }

    function rank(stage) {
        const table = dashboard.querySelector('.dash-staff tbody');
        let visible = 0;
        const rows = Array.from(table.rows);
        rows.forEach(row => {
            const data = JSON.parse(row.dataset.stages)[stage];
            row.hidden = Boolean(stage && !data);
            if (!row.hidden) visible++;
            row.querySelectorAll('[data-stat]').forEach(cell => {
                const value = stage ? data?.[cell.dataset.stat] || 0 : Number(cell.dataset.total);
                cell.textContent = count.format(value);
                if (cell.dataset.stat === 'approved') row.dataset.score = value;
            });
        });
        rows.sort((a, b) => b.dataset.score - a.dataset.score).forEach(row => table.append(row));
        dashboard.querySelector('.dash-staff .dash-empty').hidden = visible > 0;
    }

    dashboard.addEventListener('click', event => {
        const button = event.target.closest('[data-metric]');
        if (button) plot(button.dataset.metric);
    });
    dashboard.addEventListener('change', event => {
        if (event.target.id === 'dash-stage') rank(event.target.value);
    });
    const pickers = document.querySelectorAll('.dash-picker');
    document.addEventListener('click', event => {
        for (const picker of pickers) if (!picker.contains(event.target)) picker.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') for (const picker of pickers) picker.open = false;
    });
    const from = document.querySelector('.dash-picker input[name="to"]').form.elements.from;
    from.addEventListener('input', () => { from.form.elements.to.min = from.value; });

    // Keep the sidebar, search text, storefront form and open filters untouched.
    async function update() {
        if (refresh.disabled || document.hidden) return;
        refresh.disabled = true;
        const aborter = new AbortController();
        const timeout = setTimeout(() => aborter.abort(), 30000);
        try {
            const res = await fetch(location.href, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: aborter.signal });
            if (!res.ok || res.redirected) throw new Error();
            const data = await res.json();
            if (!data.html || !data.recent) throw new Error();
            if (refresh.dataset.date !== data.date) {
                location.reload();
                return;
            }
            const active = document.activeElement;
            const wasLink = active.href && active.closest('#sash-metrics,#sash-recent');
            const chartIndex = [...dashboard.querySelectorAll('.dash-bar')].indexOf(active);
            const metric = dashboard.querySelector('[data-metric][aria-pressed=true]').dataset.metric;
            const selectBefore = dashboard.querySelector('#dash-stage');
            const stage = selectBefore.value;
            const expanded = dashboard.querySelector('#dash-basis').open;
            const scroll = [...dashboard.querySelectorAll('.dash-scroll,.dash-shortages')].map(el => [el.scrollLeft, el.scrollTop]);
            dashboard.innerHTML = data.html;
            recent.innerHTML = data.recent;
            dashboard.querySelector('#dash-basis').open = expanded;
            const select = dashboard.querySelector('#dash-stage');
            select.value = stage;
            if (select.selectedIndex < 0) select.selectedIndex = 0;
            if (select.value) rank(select.value);
            plot(metric);
            let focus;
            if (active === selectBefore) focus = select;
            else if (active.matches('[data-metric]')) focus = dashboard.querySelector('[data-metric][aria-pressed=true]');
            else if (chartIndex >= 0) focus = dashboard.querySelectorAll('.dash-bar')[chartIndex];
            else if (active.closest('#dash-basis')) focus = dashboard.querySelector('#dash-basis summary');
            else if (wasLink) {
                focus = [...document.querySelectorAll('#sash-metrics a,#sash-recent a')].find(a => a.href === active.href);
            }
            focus?.focus({ preventScroll: true });
            dashboard.querySelectorAll('.dash-scroll,.dash-shortages').forEach((el, i) => {
                if (scroll[i]) el.scrollTo(...scroll[i]);
            });
            refresh.classList.remove('stale');
            refresh.querySelector('span').textContent = refresh.dataset.fresh;
            refresh.querySelector('bdi').textContent = data.updated;
        } catch {
            refresh.classList.add('stale');
            refresh.querySelector('span').textContent = refresh.dataset.stale;
        } finally {
            clearTimeout(timeout);
            refresh.disabled = false;
        }
    }
    plot('value');
    new ResizeObserver(fitTicks).observe(dashboard);
    refresh.addEventListener('click', update);
    setInterval(update, 60000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) update(); });
})();
