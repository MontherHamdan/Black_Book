<section class="mb-4">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h5 class="mb-0">مراحل المنتج ومواد كل مرحلة</h5>
        <button type="button" class="btn btn-sm btn-outline-primary" id="add-step" @disabled($stages->isEmpty())>إضافة مرحلة</button>
    </div>
    @if($stages->isEmpty())
        <a href="{{ route('inventory-sashes.stages.create') }}">تعريف مرحلة إنتاج</a>
    @endif
    <p class="text-muted mb-3">حدّد مرحلة أو أكثر لتخزين القطع السادة لهذا المنتج. تبقى القطع المخصّصة لزبون مرتبطة بطلبه.</p>
    <noscript>فعّل JavaScript لتحرير مراحل المنتج وموادها.</noscript>
    <input type="hidden" id="product-recipe" name="recipe" disabled>
    <div id="recipe-steps" class="d-grid gap-4"></div>
</section>

<template id="recipe-step-template">
    <div class="stage-card">
        <div class="stage-line">
            <span class="stage-grip mdi mdi-drag-vertical" aria-hidden="true" title="اسحب لترتيب المرحلة"></span>
            <button class="stage-toggle" type="button" aria-expanded="false">
                <span class="stage-number"></span><span class="stage-name"></span>
                <i class="mdi mdi-chevron-down stage-chevron" aria-hidden="true"></i>
            </button>
            <label class="stock-checkpoint">
                <input type="checkbox" class="stock-after">
                <span>إدخال للمخزون بعد المرحلة</span>
            </label>
            <button type="button" class="btn btn-sm btn-light move-up" aria-label="تقديم المرحلة" title="تقديم المرحلة">↑</button>
            <button type="button" class="btn btn-sm btn-light move-down" aria-label="تأخير المرحلة" title="تأخير المرحلة">↓</button>
        </div>
        <div class="stage-body" hidden>
        <div class="d-flex gap-2 flex-wrap align-items-end">
            <label class="flex-grow-1">اسم المرحلة
                <select class="form-select stage-choice" data-search-select="ابحث عن مرحلة" required>
                    <option value="">اختر المرحلة</option>
                    @foreach($stages as $stage)
                        <option value="{{ $stage->id }}"
                                data-personal="{{ (int) (\App\Services\InventorySashes\WorkshopOrderStages::role($stage) !== null) }}"
                                data-inactive="{{ (int) ! $stage->is_active }}"
                                data-conditional="{{ (int) in_array($stage->id, $conditionalStages, true) }}">{{ $stage->name_ar }}{{ $stage->is_active ? '' : ' (متوقفة)' }}</option>
                    @endforeach
                </select>
            </label>
            <button type="button" class="btn btn-outline-danger remove-step">إزالة المرحلة</button>
        </div>
        <div class="material-rows"></div>
        @if($items->isNotEmpty())
            <button type="button" class="btn btn-sm btn-outline-primary mt-3 add-material">إضافة مادة لهذه المرحلة</button>
        @else
            <a class="d-inline-block mt-3" href="{{ route('inventory-sashes.stock.create') }}">تعريف مادة في المخزون</a>
        @endif
        </div>
    </div>
</template>
<template id="recipe-material-template">
    <div class="row g-2 align-items-end mt-1">
        <label class="col-sm-6">المادة
            <select class="form-select item-choice" data-search-select="ابحث عن مادة" required>
                <option value="">اختر المادة</option>
                @foreach($items as $item)
                    <option value="{{ $item->id }}" data-measured="{{ (int) $item->is_measured }}" data-unit="{{ $item->unit }}">{{ $item->name }} ({{ $item->unit }})</option>
                @endforeach
            </select>
        </label>
        <label class="col-sm-4">الكمية للقطعة الواحدة <span class="unit text-muted"></span>
            <input class="form-control quantity" type="number" step="0.0001" min="0.0001" required>
        </label>
        <div class="col-sm-2"><button type="button" class="btn btn-sm btn-outline-danger remove-material">إزالة المادة</button></div>
    </div>
</template>

@push('scripts')
<script>
(() => {
    const form = document.getElementById('product-form');
    const steps = document.getElementById('recipe-steps');
    const field = document.getElementById('product-recipe');
    const addStep = document.getElementById('add-step');
    const initialRecipe = {{ Illuminate\Support\Js::from(old('recipe') === null ? $recipe : json_decode(is_string(old('recipe')) ? old('recipe') : '[]', true)) }};

    function cloneRow(template) {
        return document.getElementById(template).content.firstElementChild.cloneNode(true);
    }

    function disableDuplicates(selects) {
        const chosen = new Set(selects.map(select => select.value));
        for (const select of selects) {
            for (const option of select.options) {
                option.disabled = Boolean(option.value && option.value !== select.value && chosen.has(option.value));
            }
        }
    }

    function refresh() {
        const stages = Array.from(steps.children);
        disableDuplicates(stages.map(row => row.querySelector('.stage-choice')));
        addStep.disabled = stages.length >= {{ $stages->count() }};
        let blocked = false;
        let conditional = false;
        stages.forEach((stage, index) => {
            stage.querySelector('.stage-number').textContent = index + 1;
            const selected = stage.querySelector('.stage-choice');
            stage.querySelector('.stage-name').textContent = selected.value ? selected.selectedOptions[0].textContent : 'اختر المرحلة';
            const option = selected.selectedOptions[0];
            const checkpoint = stage.querySelector('.stock-after');
            const personal = option?.dataset.personal === '1';
            const inactive = option?.dataset.inactive === '1';
            checkpoint.disabled = blocked || personal || inactive || !selected.value;
            checkpoint.checked = !checkpoint.disabled && checkpoint.dataset.enabled === '1';
            const label = checkpoint.nextElementSibling;
            label.textContent = !selected.value ? 'اختر المرحلة أولًا' : inactive ? 'مرحلة متوقفة'
                : checkpoint.disabled ? 'للطلب فقط' : conditional ? 'للمخزون عند عدم التخصيص' : 'إدخال للمخزون بعد المرحلة';
            checkpoint.setAttribute('aria-label', label.textContent + ' · ' + (option?.textContent ?? ''));
            if (personal || inactive) {
                if (option.dataset.conditional === '1') conditional = true;
                else blocked = true;
            }
            stage.querySelector('.move-up').disabled = index === 0;
            stage.querySelector('.move-down').disabled = index === stages.length - 1;
            const items = Array.from(stage.querySelectorAll('.item-choice'));
            disableDuplicates(items);
            const add = stage.querySelector('.add-material');
            if (add) add.disabled = items.length >= {{ $items->count() }};
        });
    }

    function setQuantityUnit(row) {
        const option = row.querySelector('.item-choice').selectedOptions[0];
        const input = row.querySelector('.quantity');
        const increment = option?.dataset.measured === '0' ? '1' : '0.0001';
        input.step = input.min = increment;
        row.querySelector('.unit').textContent = option?.dataset.unit || '';
    }

    function appendMaterial(stage, data = {}) {
        const row = cloneRow('recipe-material-template');
        row.querySelector('.item-choice').value = data.stock_item_id ?? '';
        row.querySelector('.quantity').value = data.quantity_per_piece ?? '';
        setQuantityUnit(row);
        $(row.querySelector('.item-choice')).on('change', () => { setQuantityUnit(row); refresh(); });
        row.querySelector('.remove-material').addEventListener('click', () => { SashSelect.destroy(row); row.remove(); refresh(); });
        stage.querySelector('.material-rows').append(row);
        SashSelect.init(row);
        return row;
    }

    let nextStageId = 0;
    function expand(row, expanded) {
        row.querySelector('.stage-body').hidden = !expanded;
        row.querySelector('.stage-toggle').setAttribute('aria-expanded', String(expanded));
    }

    function appendStage(data = {}) {
        const row = cloneRow('recipe-step-template');
        const select = row.querySelector('.stage-choice');
        select.value = data.stage_id ?? '';
        const body = row.querySelector('.stage-body');
        body.id = 'stage-body-' + (++nextStageId);
        const toggle = row.querySelector('.stage-toggle');
        toggle.setAttribute('aria-controls', body.id);
        toggle.addEventListener('click', () => expand(row, body.hidden));
        expand(row, !select.value);
        row.addEventListener('invalid', () => expand(row, true), true);
        const checkpoint = row.querySelector('.stock-after');
        checkpoint.dataset.enabled = String(Number(data.stock_after ?? Boolean(data.stage_id)));
        checkpoint.addEventListener('change', () => { checkpoint.dataset.enabled = checkpoint.checked ? '1' : '0'; });
        $(select).on('change', () => {
            checkpoint.dataset.enabled = '0';
            refresh();
        });
        row.querySelector('.move-up').addEventListener('click', () => { steps.insertBefore(row, row.previousElementSibling); refresh(); });
        row.querySelector('.move-down').addEventListener('click', () => { steps.insertBefore(row.nextElementSibling, row); refresh(); });
        row.querySelector('.remove-step').addEventListener('click', () => { SashSelect.destroy(row); row.remove(); refresh(); });
        row.querySelector('.add-material')?.addEventListener('click', () => {
            const material = appendMaterial(row);
            refresh();
            $(material.querySelector('.item-choice')).select2('open');
        });
        steps.append(row);
        SashSelect.init(row);
        if (Array.isArray(data.materials)) data.materials.filter(Boolean).forEach(material => appendMaterial(row, material));
    }

    let moving = null;
    steps.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0 || !event.target.closest('.stage-grip')) return;
        moving = event.target.closest('.stage-card');
        moving.classList.add('moving');
        steps.setPointerCapture(event.pointerId);
        event.preventDefault();
    });
    steps.addEventListener('pointermove', event => {
        if (!moving || !steps.hasPointerCapture(event.pointerId)) return;
        const target = document.elementFromPoint(event.clientX, event.clientY)?.closest('.stage-card');
        if (!target || target === moving || target.parentElement !== steps) return;
        const bounds = target.getBoundingClientRect();
        const after = event.clientY > bounds.top + bounds.height / 2;
        steps.insertBefore(moving, after ? target.nextElementSibling : target);
        refresh();
    });
    steps.addEventListener('lostpointercapture', () => {
        moving?.classList.remove('moving');
        moving = null;
    });

    if (Array.isArray(initialRecipe)) initialRecipe.filter(Boolean).forEach(appendStage);
    refresh();
    addStep.addEventListener('click', () => {
        appendStage();
        refresh();
        $(steps.lastElementChild.querySelector('.stage-choice')).select2('open');
    });
    function serializeSteps() {
        return JSON.stringify(Array.from(steps.children, stage => ({
            stage_id: stage.querySelector('.stage-choice').value,
            stock_after: stage.querySelector('.stock-after').checked,
            materials: Array.from(stage.querySelector('.material-rows').children, material => ({
                stock_item_id: material.querySelector('.item-choice').value,
                quantity_per_piece: material.querySelector('.quantity').value,
            })),
        })));
    }

    const loadedRecipe = serializeSteps();
    const restoredInput = {{ Illuminate\Support\Js::from(session()->hasOldInput('recipe')) }};
    form.addEventListener('submit', () => {
        field.value = serializeSteps();
        field.disabled = !@js($stagesOnly ?? false) && !restoredInput && field.value === loadedRecipe;
    });
})();
</script>
@endpush
