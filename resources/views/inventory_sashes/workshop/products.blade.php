<div id="lines" class="stack"></div>
@if($sale)<button type="button" id="add" class="ghost">+ إضافة منتج أو تخصيص آخر</button>@endif
<template id="line">
    <div class="nest stack">
        <div class="fields">
            <label>المنتج<select required data-field="product_id">
                <option value="">اختر المنتج</option>
                @foreach($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach
            </select></label>
            <label class="short">الكمية<input type="number" min="1" max="10000" required data-field="quantity" value="1"></label>
            @if($sale)<button type="button" class="danger" data-remove>حذف البند</button>@endif
        </div>
        <div data-options class="fields"></div>
        @if($sale)
            <div class="fields">
                <label>ملاحظات التنفيذ<textarea data-field="details" maxlength="4000"></textarea></label>
                <label>صورة أو شعار حتى 10 ميغابايت<input type="file" accept="image/png,image/jpeg,image/webp" data-field="attachment"></label>
            </div>
        @else
            <div data-preview class="stack"></div>
        @endif
    </div>
</template>
@foreach($products as $product)
    <template id="spec-{{ $product->id }}">
        @if($product->colors->count())
            <label>لون المنتج<select data-field="color" required>
                <option value="">اختر اللون</option>
                @foreach($product->colors as $color)<option value="{{ $color->id }}">{{ $color->name }}</option>@endforeach
            </select></label>
        @endif
        @foreach($product->optionGroups as $group)
            @continue(!$sale && $group->display==='swatch')
            <label>{{ $group->name }}
                <select data-field="options" data-key="{{ $group->id }}" @required($group->is_required)>
                    <option value="">اختر {{ $group->name }}</option>
                    @foreach($group->values as $option)<option value="{{ $option->id }}" @selected($option->is_default)>{{ $option->name }}</option>@endforeach
                </select>
            </label>
        @endforeach
        @if($sale)
            @foreach($product->detailedQuestions as $q)
                @continue($q->answer_type==='image')
                <label data-when="{{ $q->show_when_value_id }}">{{ $q->prompt }}
                    <input data-field="answers" data-key="{{ $q->id }}" maxlength="500" @required($q->is_required && $q->answer_type!=='both')
                        @if($q->answer_type==='number') type="number" min="0.01" step="any" @endif>
                </label>
            @endforeach
        @endif
    </template>
    @unless($sale)
    <template id="usage-{{ $product->id }}">
        @forelse($steps->get($product->id,[]) as $step)
            <div data-when="{{ $conditions[$product->id][$step->stage_id] ?? '' }}">
                <b>{{ $stages[$step->stage_id]->name_ar }}</b> · {{ $stages[$step->stage_id]->per_order ? 'مع طلب الزبون' : 'للمخزون' }}
                @foreach($materials->get($step->id,[]) as $item)
                    <p>{{ $item->name }} · <strong data-amount="{{ $item->quantity_per_piece }}" data-balance="{{ $item->quantity }}"></strong> {{ $item->unit }} من أصل {{ $item->quantity }}</p>
                @endforeach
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
        $defaults = ['product_id'=>$prefill['line']->product_id,'quantity'=>min(10000,$prefill['missing']),'color'=>$options['color']??null,'options'=>$options];
    }
    $initial = $sale ? array_values(old('lines',[[]])) : [old('product_id') ? session()->getOldInput() : $defaults];
@endphp
<script>
(() => {
    const sale = @json($sale);
    const lines = document.getElementById('lines');
    let count = 0;
    function add(values = {}) {
        const index = count++;
        const row = document.getElementById('line').content.firstElementChild.cloneNode(true);
        const product = row.querySelector('[data-field=product_id]');
        const quantity = row.querySelector('[data-field=quantity]');
        const spec = row.querySelector('[data-options]');
        const preview = row.querySelector('[data-preview]');
        function bind(container, data) {
            container.querySelectorAll('[data-field]').forEach(field => {
                const {field: name, key} = field.dataset;
                field.name = (sale ? 'lines['+index+']['+name+']' : name) + (key ? '['+key+']' : '');
                const value = key ? data[name]?.[key] : data[name];
                if (field.type !== 'file' && value != null) field.value = value;
            });
        }
        function update() {
            const choices = [...spec.querySelectorAll('[data-field=options]')].map(el=>el.value);
            row.querySelectorAll('[data-when]').forEach(el=>{
                el.hidden = !!el.dataset.when && !choices.includes(el.dataset.when);
                el.querySelectorAll('input').forEach(input=>input.disabled=el.hidden);
            });
            row.querySelectorAll('[data-amount]').forEach(el=>{
                const amount = Number((el.dataset.amount * quantity.value).toFixed(6));
                el.textContent = amount;
                el.classList.toggle('danger',amount > Number(el.dataset.balance));
            });
        }
        function select(data) {
            spec.replaceChildren();
            preview?.replaceChildren();
            if (product.value) {
                spec.append(document.getElementById('spec-'+product.value).content.cloneNode(true));
                if (preview) preview.append(document.getElementById('usage-'+product.value).content.cloneNode(true));
                bind(spec,data);
            }
            update();
        }
        bind(row,values);
        select(values);
        product.addEventListener('change',()=>select({}));
        row.addEventListener('input',update);
        row.querySelector('[data-remove]')?.addEventListener('click',()=>{
            if (lines.childElementCount>1) row.remove();
        });
        lines.append(row);
    }
    document.getElementById('add')?.addEventListener('click',()=>add());
    const initial = {{ Illuminate\Support\Js::from($initial) }};
    initial.forEach(add);
})();
</script>
