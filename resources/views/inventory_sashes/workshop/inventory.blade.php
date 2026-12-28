@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'مخزون المنتجات')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-inventory.css') }}?v={{ filemtime(public_path('assets/css/workshop-inventory.css')) }}">
@endpush
@section('actions')
    <a class="ws-button ghost" href="{{ route('workshop.season') }}">أمر تجهيز للمخزون</a>
    @if($p['admin'])
        <a class="ws-button" href="{{ route('workshop.inventory.new') }}"><i class="mdi mdi-plus" aria-hidden="true"></i> تسجيل رصيد افتتاحي</a>
    @endif
    <a href="{{ route('workshop.production') }}#flow">متابعة مراحل الإنتاج</a>
    <a href="{{ route('workshop.locations') }}">الستاندات والرفوف</a>
    <a href="#entries">سجل الجرد</a>
@endsection
@section('workshop_content')
@if($sewn->isNotEmpty())
<section class="stack">
    <h2>تجهيز مخزون الموسم</h2>
    <p>القطع الجاهزة المتاحة محسوبة ضمن أرصدة المشغل أدناه.</p>
    <div class="ws-row">
        <b class="tag">جاهز بالمخزون {{ $sewn->whereNull('stage_id')->sum('quantity') }}</b>
        <b class="tag ghost">قيد التجهيز {{ $sewn->whereNotNull('stage_id')->sum('quantity') }}</b>
    </div>
    @foreach($sewn as $row)
        <div class="ws-row nest">
            <b>أمر #{{ $row->id }}</b> {{ $row->label }} <b>× {{ $row->quantity }}</b>
            <span class="push">{{ $row->stage_id ? 'قيد التجهيز' : 'جاهز بالمخزون' }} · {{ $row->stand }} {{ $row->shelf }}</span>
        </div>
    @endforeach
</section>
@endif
<section class="ws-inventory stack">
    <h2>أرصدة المشغل بالقطع</h2>
    @php($physical = $rows->sum('available'))
    @php($held = $rows->sum('held'))
    <div class="inv-totals">
        <div><i class="mdi mdi-package-variant-closed" aria-hidden="true"></i> المتاح للبيع<strong>{{ $physical - $held }}</strong></div>
        <div>المخزون الفعلي<strong>{{ $physical }}</strong></div>
        <div><i class="mdi mdi-lock-outline" aria-hidden="true"></i> المحجوز<strong>{{ $held }}</strong></div>
        <div><i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i> ناقص للإنتاج<strong>{{ $rows->sum('toProduce') }}</strong></div>
    </div>
    <p>تبقى السادة المحجوزة ضمن المخزون الفعلي حتى التجميع. تخرج القطعة المخصّصة من المخزون عند تخصيصها للتطريز. يُحسب النقص بعد احتساب أوامر الإنتاج المطابقة.</p>
    @if($rows->isNotEmpty())
        <div class="ws-row inv-filter" hidden>
            <input type="search" placeholder="ابحث بالمنتج أو اللون أو المواصفات" aria-label="بحث في مخزون المنتجات">
            <label><input type="checkbox"> المتاح فقط</label>
        </div>
        <div class="inv-grid inv-head" aria-hidden="true">
            <span>المنتج والمواصفات</span><span>الفعلي</span><span>محجوز</span><span>متاح</span><span>ناقص للإنتاج</span><span>المواقع</span>
        </div>
        @foreach($rows as $row)
            @php($reserved = $row['held'])
            <details class="inv-product" data-free="{{ $row['available'] - $reserved }}">
                <summary class="inv-grid">
                    <span class="inv-name">
                        {{ $row['label'] }}
                        @if($row['missing'])
                            <small class="d-block muted">
                                المطلوب {{ $row['reserved'] }} · ينقص المخزون {{ $row['missing'] }}
                                @if($row['missing'] > $row['toProduce'])
                                    · تغطّي الأوامر الحالية {{ $row['missing'] - $row['toProduce'] }}
                                @endif
                            </small>
                        @endif
                    </span>
                    <strong data-label="الفعلي">{{ $row['available'] }}</strong>
                    <strong data-label="محجوز">{{ $reserved }}</strong>
                    <strong data-label="متاح">{{ $row['available'] - $reserved }}</strong>
                    <strong data-label="ناقص للإنتاج"><span @class(['tag danger' => $row['toProduce']])>{{ $row['toProduce'] }}</span></strong>
                    <span class="inv-expand">التفاصيل <i class="mdi mdi-chevron-down" aria-hidden="true"></i></span>
                </summary>
                <div class="nest">
                    @forelse($row['locations'] as $id => $items)
                        @php($place = $places->get($id))
                        <div class="ws-row inv-location">
                            <b>@include('inventory_sashes.workshop.inventory-place')</b>
                            @foreach($items as $item)
                                <span>{{ $item->qty }} · {{ $item->stock_state === 'allocated' ? 'مخصّص للطلبات' : 'حرّ' }}</span>
                            @endforeach
                            @if($p['admin'] && $place && $place->kind === 'plain' && !$place->order_id)
                                <a class="ws-button ghost push" href="{{ route('workshop.inventory.new', ['variant'=>$row['variant'], 'location'=>$id]) }}">جرد الرف</a>
                            @endif
                        </div>
                    @empty
                        <p>لا توجد قطع متاحة من هذا الصنف حاليًا.</p>
                    @endforelse
                    <div class="ws-row inv-location">
                        @if($row['batch'])
                            <a href="{{ route('workshop.inventory.units', $row['variant']) }}">القطع وسجل حركتها</a>
                        @endif
                        @if($p['admin'] && empty($row['prepared']))
                            <a href="{{ route('workshop.inventory.new', $row['batch'] ? ['variant'=>$row['variant']] : ['line'=>$row['line']]) }}">تسجيل رصيد افتتاحي لهذا الصنف</a>
                        @endif
                        @if($row['toProduce'])
                            <a class="ws-button push" href="{{ route('workshop.production.new', ['line'=>$row['line']]) }}">إنتاج الناقص ({{ $row['toProduce'] }})</a>
                        @elseif($row['missing'])
                            <span class="push">أوامر الإنتاج الحالية تغطّي النقص.</span>
                        @endif
                    </div>
                </div>
            </details>
        @endforeach
        <p role="status" id="no-stock-results" hidden>لا توجد أصناف تطابق البحث.</p>
    @else
        <p>لا توجد قطع أو طلبات مفتوحة. ابدأ بتسجيل القطع الموجودة على الرفوف.</p>
    @endif
</section>
<section id="entries" class="stack">
    <h2>سجل الرصيد الافتتاحي والجرد</h2>
    @forelse($entries as $entry)
        @php($place = $places->get($entry->location_id))
        <div class="entry">
            <div class="ws-row">
                <span class="tag {{ $entry->delta < 0 ? 'danger' : '' }}"><bdi dir="ltr">{{ $entry->delta > 0 ? '+' : '' }}{{ $entry->delta }}</bdi> {{ $entry->kind === 'opening' ? 'رصيد افتتاحي' : 'تسوية جرد' }}</span>
                <a href="{{ route('workshop.inventory.units', $entry->variant) }}">{{ $entry->label }}</a>
                <span class="push">@include('inventory_sashes.workshop.inventory-place')</span>
            </div>
            <div class="ws-row">
                <span>الرصيد الحرّ قبل الحركة {{ $entry->before_qty }}</span>
                @if($entry->allocated)<span>حُجز للطلبات {{ $entry->allocated }}</span>@endif
                <b>الرصيد الحرّ بعدها {{ $entry->before_qty + $entry->delta - $entry->allocated }}</b>
                <small>{{ $entry->name }} · <bdi>{{ $entry->created_at }}</bdi></small>
                @if($p['admin'] && !$place->order_id)
                    <a class="push" href="{{ route('workshop.inventory.new', ['variant'=>$entry->variant, 'location'=>$entry->location_id]) }}">جرد الرف</a>
                @endif
            </div>
            @if($entry->note)<p>{{ $entry->note }}</p>@endif
        </div>
    @empty<p>لم يُسجّل رصيد افتتاحي أو جرد بعد.</p>@endforelse
    @include('inventory_sashes.workshop.pages', ['pages'=>$entries])
</section>
@endsection
@push('scripts')
<script>
(() => {
    const controls = document.querySelector('.inv-filter');
    if (!controls) return;
    const query = controls.querySelector('[type=search]');
    const available = controls.querySelector('[type=checkbox]');
    const rows = [...document.querySelectorAll('.inv-product')];
    const normalize = text => text.toLowerCase().replace(/[أإآ]/g,'ا').replace(/[ً-ْ]/g,'');
    function filter() {
        const terms = normalize(query.value.trim()).split(/\s+/);
        rows.forEach(row => {
            const label = normalize(row.querySelector('.inv-name').textContent);
            row.hidden = (available.checked && Number(row.dataset.free) === 0) || !terms.every(word => label.includes(word));
        });
        document.getElementById('no-stock-results').hidden = rows.some(row => !row.hidden);
    }
    controls.addEventListener('input', filter);
    controls.hidden = false;
    filter();
})();
</script>
@endpush
