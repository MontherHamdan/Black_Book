@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $count === null ? 'تسجيل رصيد افتتاحي' : 'جرد الرف')
@section('actions')
    <a href="{{ route('workshop.inventory') }}">رجوع لمخزون المنتجات</a>
    <a href="{{ route('workshop.locations') }}">إدارة الستاندات والرفوف</a>
@endsection
@section('workshop_content')
<section class="ws-production-form stack">
    <form method="post" action="{{ route('workshop.inventory.store') }}" class="stack"
          @if($count !== null) data-confirm="سيتم تعديل المتاح في هذا الموقع فقط. ستبقى القطع المحجوزة وقيد الإنتاج كما هي." @endif>
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @if($count === null)
            <input type="hidden" name="kind" value="opening">
            <h2>القطع السادة الجاهزة على الرف</h2>
            <p>سجّل القطع السادة الموجودة على الرف مرة واحدة، وافصل المقصوص عن المخيط. حدّد آخر مرحلة مكتملة ومواصفات كل صنف وموقعه.</p>
            @include('inventory_sashes.workshop.products', ['sale'=>false, 'opening'=>true])
            <div class="fields">
                <label>الستاند والرف
                    <select name="location_id" required>
                        <option value="">اختر موقع القطع</option>
                        @foreach($shelves as $place)
                            <option value="{{ $place->id }}" @selected(old('location_id') == $place->id)>@include('inventory_sashes.workshop.inventory-place')</option>
                        @endforeach
                        <option value="new" @selected(old('location_id', $shelves->isEmpty() ? 'new' : '') === 'new')>＋ إضافة ستاند أو رف للسادة</option>
                    </select>
                </label>
                <label data-new-place hidden>اسم الستاند<input name="stand" maxlength="80" value="{{ old('stand') }}" placeholder="مثلاً ستاند الأوشحة"></label>
                <label data-new-place hidden>الرف (اختياري)<input name="shelf" maxlength="80" value="{{ old('shelf') }}" placeholder="اتركه فارغًا لاستخدام الستاند كاملًا"></label>
                <label>ملاحظة (اختياري)<input name="note" maxlength="500" value="{{ old('note') }}"></label>
            </div>
            <div class="notice">تُحجز القطع للطلبات المطابقة حسب الأقدم، ويبقى الفائض متاحًا في هذا الموقع. لا تُخصم مواد ولا تُسجّل عمولات عند إدخال الرصيد.</div>
        @else
            @php($item = $prefill['line'])
            @php($options = json_decode($item->options, true))
            <h2>{{ $item->label }}</h2>
            <div class="ws-row nest">
                <b>@include('inventory_sashes.workshop.inventory-place', ['place'=>$location])</b>
                <span class="tag">المتاح المسجّل {{ $count }}</span>
            </div>
            <input type="hidden" name="kind" value="count">
            <input type="hidden" name="expected" value="{{ $count }}">
            <input type="hidden" name="product_id" value="{{ $item->product_id }}">
            <input type="hidden" name="variant" value="{{ $item->variant }}">
            <input type="hidden" name="location_id" value="{{ $location->id }}">
            @foreach($options as $key=>$value)
                <input type="hidden" name="{{ $key === 'color' ? 'color' : 'options['.$key.']' }}" value="{{ $value }}">
            @endforeach
            <p>عدّ القطع السادة المتاحة فقط. استبعد المحجوز وما زال قيد الإنتاج. أدخل العدد الفعلي كاملًا وسنحسب الفرق.</p>
            <div class="fields">
                <label>العدد الفعلي المتاح<input name="quantity" type="number" required min="0" max="{{ $count + 10000 }}" value="{{ old('quantity') }}"></label>
                <label>سبب التعديل<input name="note" maxlength="500" required value="{{ old('note') }}" placeholder="مثلاً قطع تالفة"></label>
            </div>
            <div class="notice" id="adjustment" role="status">تُحجز الزيادة للطلبات المطابقة تلقائيًا.</div>
        @endif
        <div class="ws-row">
            <button>{{ $count === null ? 'حفظ الرصيد الافتتاحي' : 'حفظ الجرد' }}</button>
            <a href="{{ route('workshop.inventory') }}">إلغاء</a>
        </div>
    </form>
</section>
@endsection
@if($count !== null)
    @push('scripts')
        <script>
        (() => {
            const actual = document.querySelector('.ws-production-form [name=quantity]');
            const current = Number(actual.form.elements.expected.value);
            const output = document.getElementById('adjustment');
            function showChange() {
                const delta = actual.valueAsNumber - current;
                output.classList.toggle('warn', delta < 0);
                output.textContent = !actual.validity.valid ? 'أدخل عدد القطع المتاحة في هذا الموقع.'
                    : delta === 0 ? 'العدد مطابق للرصيد المسجّل.'
                    : delta < 0 ? 'سيُنقص الرصيد بمقدار ' + Math.abs(delta) + ' قطعة.'
                    : 'ستُضاف ' + delta + ' قطعة. تُحجز الزيادة للطلبات المطابقة تلقائيًا.';
            }
            actual.addEventListener('input', showChange);
            showChange();
        })();
        </script>
    @endpush
@else
    @push('scripts')
        <script>
        (() => {
            const place = document.querySelector('.ws-production-form [name=location_id]');
            function toggleFields() {
                const adding = place.value === 'new';
                place.form.querySelectorAll('[data-new-place]').forEach(label => {
                    label.hidden = !adding;
                    label.querySelector('input').disabled = !adding;
                });
                place.form.elements.stand.required = adding;
            }
            place.addEventListener('change', toggleFields);
            toggleFields();
        })();
        </script>
    @endpush
@endif
