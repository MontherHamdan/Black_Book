(() => {
    const modal = document.getElementById('orderDiscountModal');
    const field = id => document.getElementById(id);

    function renderBadge(discount, showCode = false) {
        if (!discount) {
            const empty = document.createElement('span');
            empty.className = 'no-discount';
            empty.textContent = '—';
            return empty;
        }

        const button = document.createElement('button');
        const variant = discount.is_group
            ? (discount.incomplete ? 'badge-group-warn' : 'badge-group-ok')
            : 'badge-individual';
        const type = discount.is_group ? 'مجموعة' : 'فردي';
        const label = discount.is_group && !showCode ? (discount.name || discount.code) : discount.code;

        button.type = 'button';
        button.className = `badge-discount order-discount-trigger ${variant}`;
        button.dataset.bsToggle = 'modal';
        button.dataset.bsTarget = '#orderDiscountModal';
        button.dataset.orderDiscount = JSON.stringify(discount);
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-controls', 'orderDiscountModal');
        button.innerHTML = `
            <i class="fas ${discount.is_group ? 'fa-users' : 'fa-user'}" aria-hidden="true"></i>
            <span class="order-discount-label" dir="rtl">
                ${type} <bdi></bdi>
                <span class="d-block" data-group-summary></span>
            </span>
            ${discount.locked ? '<i class="fas fa-lock" aria-hidden="true"></i>' : ''}
            <i class="fas fa-info-circle" aria-hidden="true"></i>
        `;
        button.querySelector('bdi').textContent = label;

        if (discount.is_group) {
            const count = Number(discount.group_count ?? 0);
            const amount = Number(discount.group_discount ?? 0);
            const displayAmount = amount % 1 ? amount.toFixed(2) : amount;
            button.querySelector('[data-group-summary]').textContent = discount.incomplete
                ? `${count}/${discount.required_count} طلب`
                : `${count} طلب · خصم ${displayAmount} د`;
        }

        return button;
    }

    function showGroupDetails(discount) {
        const { current, next, linked } = discount.group_plans ?? {};
        const planLabel = (plan, fallback) => plan
            ? [plan.title, plan.range].filter(Boolean).join(' · ')
            : fallback;
        const remainingLabel = count => `متبقي ${count} طلب`;
        const linkedProgress = {
            applied: 'الخطة مطبّقة حاليًا',
            passed: 'المجموعة تجاوزت مدى الخطة',
            no_range: 'الخطة بدون مدى طلبات',
        };

        field('groupDiscountCount').textContent = discount.group_count;
        const target = discount.group_target;
        field('groupDiscountTargetRow').hidden = !target;
        field('groupDiscountTarget').textContent = target ? `${target.count} طلب` : '';
        field('groupDiscountTargetRemaining').textContent = target
            ? (target.remaining > 0 ? `${remainingLabel(target.remaining)} للوصول للعدد المتوقع` : 'تم الوصول للعدد المتوقع')
            : '';
        field('groupDiscountCurrentPlan').textContent = planLabel(current, 'لا توجد خطة مطبّقة عند العدد الحالي');
        field('groupDiscountNextPlan').textContent = planLabel(next, 'لا توجد خطة تالية');
        field('groupDiscountNextRemaining').textContent = next ? remainingLabel(next.remaining) : '';
        field('groupDiscountLinkedPlan').textContent = planLabel(linked, 'لا توجد خطة مرتبطة بهذا الكود');
        field('groupDiscountLinkedRemaining').textContent = linked?.status === 'pending'
            ? remainingLabel(linked.remaining)
            : (linkedProgress[linked?.status] ?? '');
    }

    modal.addEventListener('show.bs.modal', event => {
        const discount = JSON.parse(event.relatedTarget.dataset.orderDiscount);
        const money = value => `${Number(value ?? 0).toFixed(2)} د.أ`;

        field('orderDiscountTitleText').textContent = discount.is_group ? 'تفاصيل خصم المجموعة' : 'تفاصيل الخصم الفردي';
        field('orderDiscountCode').textContent = discount.code;
        field('orderDiscountNameRow').hidden = !discount.name;
        field('orderDiscountNameLabel').textContent = discount.is_group ? 'اسم المجموعة' : 'اسم الخصم';
        field('orderDiscountName').textContent = discount.name ?? '';
        field('orderDiscountGroupDetails').hidden = !discount.is_group;
        if (discount.is_group) {
            showGroupDetails(discount);
        }

        const summary = field('orderDiscountSummary');
        if (summary) {
            const info = discount.summary;
            summary.hidden = !info;
            field('orderDiscountPrice').hidden = Boolean(info);
            if (info) {
                field('orderDiscountValue').textContent = info.percent ? `${info.value}%` : money(info.value);
                field('orderDiscountUsage').textContent = discount.is_group ? '' : `استُخدم في ${info.count} طلب ملابس`;
                return;
            }
        }
        field('orderDiscountLocked').classList.toggle('d-none', !discount.locked);
        field('orderDiscountOriginalPrice').textContent = money(discount.original_price);
        field('orderDiscountAmount').textContent = money(discount.discount_amount);
        field('orderDiscountAppliedPrice').textContent = money(discount.applied_price);
    });

    document.querySelectorAll('[data-order-discount-cell]').forEach(cell => {
        cell.replaceWith(renderBadge(JSON.parse(cell.dataset.orderDiscountCell), cell.hasAttribute('data-show-code')));
    });

    window.orderDiscountDetails = { renderBadge };
})();
