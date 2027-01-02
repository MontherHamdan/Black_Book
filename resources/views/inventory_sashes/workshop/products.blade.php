<div id="lines" class="stack"></div>
@if($sale)
    <button type="button" id="add" class="ghost"><i class="mdi mdi-plus" aria-hidden="true"></i> إضافة منتج آخر</button>
    @foreach($products as $product)
        @foreach($product->detailedQuestions as $question)
            @if($question->suggestions)
                <datalist id="suggestions-{{ $question->id }}">
                    @foreach(preg_split('/\R/u', $question->suggestions, -1, PREG_SPLIT_NO_EMPTY) as $suggestion)
                        <option value="{{ trim($suggestion) }}"></option>
                    @endforeach
                </datalist>
            @endif
        @endforeach
    @endforeach
@endif
<template id="line">
    <div class="nest stack">
        @if($sale)
            <div class="ws-row">
                <h3>المنتج <span data-line-number></span></h3>
                <button type="button" class="danger push" data-remove><i class="mdi mdi-trash-can-outline" aria-hidden="true"></i> حذف المنتج</button>
            </div>
        @endif
        <div class="fields">
            <div class="ws-product-picker">
                <label>المنتج</label>
                <select required data-field="product_id" data-search-select="ابحث باسم المنتج">
                    <option value="">اختر المنتج</option>
                    @foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach
                </select>
            </div>
            <label class="short">الكمية<input type="number" min="1" max="10000" required data-field="quantity" value="{{ !empty($opening) ? '' : '1' }}"></label>
            @if($sale)
                <div class="ws-line-prices" data-prices hidden>
                    <div>سعر القطعة<strong data-unit-price></strong></div>
                    <div>الإضافات<strong data-extras-price></strong></div>
                    <div>السعر النهائي<strong data-final-price></strong></div>
                    <div data-quantity-total hidden>مجموع الكمية<strong data-line-price></strong></div>
                </div>
            @endif
        </div>
        <div data-options class="fields"></div>
        @if($sale)
            <p data-placement-hint hidden></p>
            <div class="fields" data-extras>
                <label>ملاحظات التنفيذ<textarea data-field="details" maxlength="4000"></textarea></label>
                <label data-attachment>صورة أو شعار حتى 10 ميغابايت<input type="file" accept="image/png,image/jpeg,image/webp" data-field="attachment"></label>
            </div>
        @elseif(empty($opening))
            <div data-preview class="stack"></div>
        @endif
    </div>
</template>
@foreach($products as $product)
    <template id="spec-{{ $product->id }}" data-kind="{{ $product->wear_kind }}" @if($sale)
        data-price="{{ $product->price === null ? '' : $pricing->cents($product->price) }}"
        data-extra="{{ $pricing->cents($product->extra_placement_price) }}" @endif>
        @if(!empty($opening) && empty($season) && !$product->has_route)
            <p class="notice warn">يمكنك تسجيل الرصيد الآن. قبل إدخال طلبات لهذا المنتج، حدّد
                <a href="{{ route('inventory-sashes.products.show', $product) }}#stages" target="_blank" rel="noopener">مراحل الإنتاج</a>.
            </p>
        @endif
        @php
            $checkpoints = isset($stockStages) ? $stockStages->get($product->id, collect()) : collect();
        @endphp
        @if($checkpoints->isNotEmpty())
            <label>{{ !empty($season) ? 'دخول المخزون' : 'آخر مرحلة مكتملة' }}
                <select data-field="completed_stage" required>
                    @foreach($checkpoints as $stage)
                        <option value="{{ $stage->id }}" @selected(\App\Services\InventorySashes\WorkshopBlanks::sewing($stage))
                                data-prepared="{{ (int) !\App\Services\InventorySashes\WorkshopStock::isCut($stage) }}"
                                data-condition="{{ $stage->option_id }}" data-exclude="{{ implode(',', $stage->exclude) }}">
                            بعد {{ preg_replace('/\s*\(تجريبي\)$/u', '', $stage->name_ar) }}
                        </option>
                    @endforeach
                </select>
                <small data-no-stock-stage hidden>لا توجد مرحلة تخزين مفعّلة لهذه المواصفات.</small>
            </label>
        @endif
        @if($sale && \App\Services\InventorySashes\WorkshopBlanks::selectable($product))
            <label>التخصيص
                <select data-field="plain">
                    <option value="0">مطرّز</option>
                    <option value="1">سادة بدون تطريز</option>
                </select>
            </label>
        @endif
        @if($product->colors->count())
            <label>@if($sale && $product->wear_kind === 'sash')<span class="ws-swatch" data-swatch="cloth"></span> لون الوشاح@else لون المنتج @endif<select data-field="color" required>
                <option value="">اختر اللون</option>
                @foreach($product->colors as $color)<option value="{{ $color->id }}" data-hex="{{ $color->hex }}">{{ $color->name }}</option>@endforeach
            </select></label>
        @endif
        @foreach($product->optionGroups as $group)
            @continue(!$sale && empty($season) && $checkpoints->isEmpty() && $group->display==='swatch')
            <label @if($checkpoints->isNotEmpty() && $group->display === 'swatch') data-prepared-field @endif>@if($sale && $product->wear_kind === 'sash' && $group->display === 'swatch')<span class="ws-swatch" data-swatch="thread"></span> @endif{{ $group->name }}
                <select data-label="{{ $group->name }}" data-field="options" data-key="{{ $group->id }}" @required($group->is_required)>
                    <option value="">اختر {{ $group->name }}</option>
                    @foreach($group->values as $option)
                        @php
                            $delta = $sale ? $pricing->cents($option->price_delta) : 0;
                        @endphp
                        <option value="{{ $option->id }}" data-hex="{{ $option->hex }}" @selected($option->is_default) @if($delta) data-delta="{{ $delta }}" @endif>
                            {{ $option->name }}@if($delta) (&lrm;{{ $delta > 0 ? '+' : '' }}{{ $option->price_delta }} د.أ)@endif
                        </option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @if($checkpoints->isNotEmpty() || !empty($season))
            @foreach(\App\Services\InventorySashes\WorkshopBlanks::measurements($product) as $q)
                <label @if(empty($season)) data-prepared-field @endif>{{ $q->prompt }}
                    <input data-field="answers" data-key="{{ $q->id }}" maxlength="50" required
                           @if($q->answer_type === 'number') type="number" min="0.01" step="any" @endif>
                </label>
            @endforeach
        @endif
        @if($sale)
            @foreach($product->questions as $q)
                <label>{{ $q->prompt }}
                    <input data-field="basic" data-key="{{ $q->id }}" maxlength="500" required>
                </label>
            @endforeach
            @php
                $writing = $product->wear_kind === 'sash' ? $product->detailedQuestions->where('is_placement', true) : collect();
                $examples = ['يمين' => 'أحمد محمود. 2026', 'شمال' => 'هندسة وعمارة. eng', 'من الخلف' => 'الحمد لله'];
            @endphp
            @if($writing->isNotEmpty())
                <div class="ws-writing">
                    <h4>كتابة الوشاح</h4>
                    <small>الأطراف والكتابة بنفس اللون. الكتابة من الخلف متاحة للوشاح الملكي فقط.</small>
                    <div class="ws-writing-grid">
                        @foreach($writing as $q)
                            @continue(str_contains($q->prompt, 'بالعرض') && !collect($initialLines ?? [])->contains(fn($line) => filled($line['answers'][$q->id] ?? null)))
                            @php
                                $side = \App\Services\InventorySashes\WorkshopLineDetails::side($q->prompt);
                            @endphp
                            <label data-when="{{ $q->show_when_value_id }}" @if(str_contains($q->prompt, 'بالعرض')) data-historical @endif>
                                @include('inventory_sashes.workshop.order-placement', ['field' => ['label' => $side]])
                                <span>{{ $side }}
                                    <textarea rows="2" data-field="answers" data-label="{{ $side }}" data-placement data-key="{{ $q->id }}" maxlength="500"
                                        dir="auto" @required($q->is_required) placeholder="{{ isset($examples[$side]) ? 'مثال · '.$examples[$side] : '' }}"></textarea>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif
            @foreach($product->detailedQuestions as $q)
                @continue($writing->contains('id', $q->id))
                @if($q->answer_type !== 'image')
                    <label data-when="{{ $q->show_when_value_id }}">{{ $q->prompt }}
                        @if($q->is_placement)
                            <textarea rows="2" data-field="answers" data-label="{{ $q->prompt }}" data-key="{{ $q->id }}" maxlength="500" dir="auto" data-placement @required($q->is_required)></textarea>
                        @else
                        <input data-field="answers" data-label="{{ $q->prompt }}" data-key="{{ $q->id }}" maxlength="500" @required($q->is_required)
                            @if($q->is_placement) data-placement @endif
                            @if($q->suggestions) list="suggestions-{{ $q->id }}" @endif
                            @if($q->answer_type === 'number') type="number" min="0.01" step="any" @endif>
                        @endif
                    </label>
                @endif
                @if(in_array($q->answer_type, ['image', 'both']))
                    <label data-image data-when="{{ $q->show_when_value_id }}">{{ $q->prompt }} · حتى 10 ميغابايت
                        <input type="file" accept="image/png,image/jpeg,image/webp" data-field="images" data-key="{{ $q->id }}" @required($q->is_required)>
                    </label>
                @endif
            @endforeach
        @endif
    </template>
    @unless($sale || !empty($opening))
    <template id="usage-{{ $product->id }}">
        @forelse($steps->get($product->id,[]) as $step)
            <div class="ws-phase" data-when="{{ $conditions[$product->id][$step->stage_id]->option_id ?? '' }}">
                <div>
                    <b>{{ $stages[$step->stage_id]->name_ar }}</b>
                    <small>{{ !config('workshop.self_service', true) && \App\Services\InventorySashes\WorkshopStock::perOrder($product, $stages[$step->stage_id]) ? 'بعد الحجز للزبون' : 'للمخزون' }}</small>
                </div>
                <div>
                    @foreach($materials->get($step->id,[]) as $item)
                        <div class="ws-material">
                            <b>{{ $item->name }}</b>
                            <span>المطلوب <strong data-amount="{{ $item->quantity_per_piece }}" data-balance="{{ $item->quantity }}"></strong> {{ $item->unit }}</span>
                            <span>المتوفر {{ $item->quantity }} {{ $item->unit }}</span>
                            <strong class="ws-shortage" hidden>الرصيد غير كافٍ</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="warn">هذا المنتج بحاجة إلى تعريف مسار إنتاج أولاً.</p>
        @endforelse
    </template>
    @endunless
@endforeach
@php
    $defaults = [];
    if (!$sale && $prefill) {
        $options = json_decode($prefill['line']->options,true);
        $defaults = ['product_id'=>$prefill['line']->product_id,'quantity'=>empty($opening) ? min(10000,$prefill['missing']) : '', 'color'=>$options['color']??null,'options'=>$options];
    }
    $oldLines = old('lines', $initialLines ?? []);
    $initial = $sale ? (is_array($oldLines) ? array_values(array_filter($oldLines, 'is_array')) : []) : [old('product_id') ? session()->getOldInput() : $defaults];
@endphp
@push('scripts')
<script>
(() => {
    const sale = @json($sale);
    const uploads = {{ Illuminate\Support\Js::from($existingUploads ?? []) }};
    const searchable = window.jQuery?.fn.select2 && typeof SashSelect !== 'undefined';
    const lines = document.getElementById('lines');
    const addButton = document.getElementById('add');
    let count = 0;
    function summarize() {
        if (!sale) return;
        let total = 0;
        [...lines.children].forEach((row, index) => {
            row.querySelector('[data-line-number]').textContent = index + 1;
            row.querySelector('[data-remove]').hidden = lines.childElementCount === 1;
            if (row.querySelector('[data-field=product_id]').value) {
                total += Math.max(0, Number(row.querySelector('[data-field=quantity]').value));
            }
        });
        document.getElementById('order-quantity').textContent = 'عدد القطع ' + total;
        addButton.disabled = lines.childElementCount >= 100;
        lines.dispatchEvent(new Event('lineschange'));
    }
    function add(values = {}) {
        const index = count++;
        const row = document.getElementById('line').content.firstElementChild.cloneNode(true);
        const product = row.querySelector('[data-field=product_id]');
        const productLabel = row.querySelector('.ws-product-picker label');
        product.id = 'ws-product-' + index;
        productLabel.htmlFor = product.id;
        const quantity = row.querySelector('[data-field=quantity]');
        const spec = row.querySelector('[data-options]');
        const preview = row.querySelector('[data-preview]');
        const extras = row.querySelector('[data-extras]');
        function bind(container, data) {
            container.querySelectorAll('[data-field]').forEach(field => {
                const {field: name, key} = field.dataset;
                field.name = (sale ? 'lines['+index+']['+name+']' : name) + (key ? '['+key+']' : '');
                const value = key ? data[name]?.[key] : data[name];
                if (field.type !== 'file' && value != null) field.value = value;
                else if (name === 'options' && data.id) field.value = '';
            });
        }
        if (sale && values.id) {
            const id = document.createElement('input');
            id.type = 'hidden';
            id.name = 'lines[' + index + '][id]';
            id.value = values.id;
            row.append(id);
        }
        function retainedImages() {
            row.querySelectorAll('[data-existing-image]').forEach(node => node.remove());
            const previous = uploads[values.id];
            if (!previous || String(previous.product) !== product.value) return;
            for (const [key, file] of Object.entries(previous.files)) {
                const main = key === 'attachment';
                const field = extras.querySelector(main ? '[data-field=attachment]' : '[data-field=images][data-key="'+key+'"]');
                const archived = key.startsWith('old-');
                if (!field && !archived) continue;
                const box = document.createElement('span');
                box.dataset.existingImage = '';
                box.className = 'ws-retained';
                const link = document.createElement('a');
                link.href = file.url;
                link.target = '_blank';
                link.rel = 'noopener';
                const photo = new Image();
                photo.src = file.url;
                photo.alt = file.label;
                link.append(photo);
                const remove = document.createElement('input');
                remove.type = 'checkbox';
                remove.value = '1';
                remove.name = 'lines[' + index + ']' + (main ? '[remove_attachment]' : '[remove_images][' + key + ']');
                const needed = field?.required;
                remove.checked = !!(main ? values.remove_attachment : values.remove_images?.[key]);
                if (needed) {
                    field.required = remove.checked;
                    remove.onchange = () => { field.required = remove.checked; };
                }
                const label = document.createElement('label');
                label.append(remove, ' حذف الصورة الحالية');
                box.append(link, label);
                if (archived) {
                    box.prepend(file.label);
                    extras.append(box);
                } else {
                    field.closest('label').after(box);
                    if (!main) box.dataset.when = field.closest('label').dataset.when;
                }
            }
        }
        function update() {
            const choices = [...spec.querySelectorAll('[data-field=options]')].map(el=>el.value);
            const stage = spec.querySelector('[data-field=completed_stage]');
            if (stage) {
                for (const option of stage.options) {
                    const {condition, exclude} = option.dataset;
                    option.disabled = option.hidden = (!!condition && !choices.includes(condition))
                        || (!!exclude && exclude.split(',').some(id => choices.includes(id)));
                }
                if (!stage.selectedOptions[0] || stage.selectedOptions[0].disabled) {
                    stage.value = stage.querySelector('option:enabled')?.value ?? '';
                }
                const missing = !stage.value;
                const hint = spec.querySelector('[data-no-stock-stage]');
                hint.hidden = !missing;
                stage.setCustomValidity(missing ? hint.textContent : '');
                const prepared = stage.selectedOptions[0]?.dataset.prepared === '1';
                spec.querySelectorAll('[data-prepared-field]').forEach(label => {
                    label.hidden = !prepared;
                    label.querySelector('input,select').disabled = !prepared;
                });
            }
            const plain = spec.querySelector('[data-field=plain]')?.value === '1';
            const writing = spec.querySelector('.ws-writing');
            if (writing) writing.hidden = plain;
            row.querySelectorAll('[data-when]').forEach(el=>{
                el.hidden = !!el.dataset.when && !choices.includes(el.dataset.when);
                if (plain && (el.querySelector('[data-placement]') || (el.hasAttribute('data-image') && !el.querySelector('input:required')))) el.hidden = true;
                if (el.hasAttribute('data-historical') && !el.querySelector('textarea').value) el.hidden = true;
                el.querySelectorAll('input,textarea').forEach(input=>input.disabled=el.hidden);
            });
            if (sale) {
                for (const swatch of spec.querySelectorAll('[data-swatch]')) {
                    const hex = swatch.parentElement.querySelector('option:checked')?.dataset.hex;
                    const valid = /^#[a-f0-9]{6}$/i.test(hex);
                    swatch.style.backgroundColor = valid ? hex : 'transparent';
                    if (valid) spec.style.setProperty('--' + swatch.dataset.swatch, hex);
                    else spec.style.removeProperty('--' + swatch.dataset.swatch);
                }
                const attachment = row.querySelector('[data-attachment]');
                attachment.hidden = plain || !!extras.querySelector('[data-field=images]:enabled');
                attachment.querySelector('input').disabled = attachment.hidden;
            }
            row.querySelectorAll('[data-amount]').forEach(el=>{
                const amount = Number((el.dataset.amount * quantity.value).toFixed(6));
                el.textContent = amount;
                el.closest('.ws-material').querySelector('.ws-shortage').hidden = amount <= Number(el.dataset.balance);
            });
        }
        function select(data) {
            spec.replaceChildren();
            preview?.replaceChildren();
            if (extras) {
                extras.hidden = !product.value;
                extras.querySelectorAll('[data-image]').forEach(el => el.remove());
            }
            if (product.value) {
                spec.append(document.getElementById('spec-'+product.value).content.cloneNode(true));
                if (preview) preview.append(document.getElementById('usage-'+product.value).content.cloneNode(true));
                bind(spec,data);
                spec.querySelectorAll('[data-image]').forEach(el => extras.append(el));
            }
            if (sale) retainedImages();
            update();
        }
        bind(row,values);
        select(values);
        function changeProduct() {
            if (sale) {
                extras.querySelector('[data-field=attachment]').value = '';
                extras.querySelector('[data-field=details]').value = '';
            }
            select({});
            summarize();
        }
        spec.addEventListener('change', update);
        quantity.addEventListener('input', () => {
            update();
            summarize();
        });
        row.querySelector('[data-remove]')?.addEventListener('click', () => {
            if (lines.childElementCount > 1) {
                if (searchable) SashSelect.destroy(row);
                row.remove();
                summarize();
            }
        });
        lines.append(row);
        if (searchable) {
            SashSelect.init(row);
            $(product).on('change.sash', changeProduct);
            const picker = row.querySelector('.select2-selection');
            productLabel.id = product.id + '-label';
            picker.setAttribute('aria-labelledby', productLabel.id + ' ' + picker.getAttribute('aria-labelledby'));
            // The label must open only Select2, without activating the native menu.
            productLabel.addEventListener('click', event => {
                event.preventDefault();
                $(product).select2('open');
            });
            return picker;
        }
        product.addEventListener('change', changeProduct);
        return product;
    }
    addButton?.addEventListener('click', () => {
        add().focus();
        summarize();
    });
    if (sale) {
        lines.addEventListener('loadorder', ({detail}) => {
            lines.replaceChildren();
            if (detail.rows) lines.append(...detail.rows);
            else (detail.lines.length ? detail.lines : [{}]).forEach(add);
            summarize();
        });
    }
    const initial = {{ Illuminate\Support\Js::from($initial) }};
    (initial.length ? initial : [{}]).forEach(add);
    summarize();
})();
</script>
@endpush
