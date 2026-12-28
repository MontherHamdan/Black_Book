@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الإنتاج والاحتياج')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-production.css') }}?v={{ filemtime(public_path('assets/css/workshop-production.css')) }}">
@endpush
@section('actions')
    <a class="ws-button ghost" href="{{ route('workshop.production.new') }}">قص للمخزون فقط</a>
    <a href="{{ route('workshop.bags') }}">الحجز والأكياس</a>
    <a class="ws-button" href="{{ route(config('workshop.self_service', true) ? 'workshop.season' : 'workshop.production.new') }}"><i class="mdi mdi-plus" aria-hidden="true"></i> أمر إنتاج جديد</a>
    <a href="{{ route('workshop.inventory') }}"><i class="mdi mdi-package-variant-closed" aria-hidden="true"></i> مخزون المنتجات</a>
    @if($p['admin'])<a href="{{ route('inventory-sashes.products.index') }}">المنتجات واستهلاك المواد</a>@endif
@endsection
@section('workshop_content')
<nav class="ws-tabs ws-production-tabs" role="tablist" aria-label="الإنتاج والاحتياج">
    <a id="flow-tab" class="active" href="#flow" role="tab" data-bs-toggle="tab" data-bs-target="#flow-panel"
       aria-controls="flow-panel" aria-selected="true">
        <i class="mdi mdi-view-dashboard-outline" aria-hidden="true"></i> متابعة المراحل
    </a>
    <a id="needs-tab" href="#needs" role="tab" data-bs-toggle="tab" data-bs-target="#needs-panel"
       aria-controls="needs-panel" aria-selected="false">
        <i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i> احتياج الطلبات
    </a>
    <a id="history-tab" href="#history" role="tab" data-bs-toggle="tab" data-bs-target="#history-panel"
       aria-controls="history-panel" aria-selected="false">
        <i class="mdi mdi-history" aria-hidden="true"></i> سجل الأوامر
    </a>
</nav>
<div class="tab-content">
    @include('inventory_sashes.workshop.production-flow')
    @include('inventory_sashes.workshop.production-needs')
    <section id="history-panel" class="tab-pane stack" role="tabpanel" aria-labelledby="history-tab" tabindex="0">
        <div class="ws-row">
            <h2>سجل أوامر الإنتاج</h2>
            <span class="tag ghost">{{ $filters ? 'نتائج البحث' : 'عدد الأوامر' }} · {{ $batches->total() }}</span>
        </div>
        @if($errors->historyFilters->any())
            <div class="notice warn" role="alert">{{ $errors->historyFilters->first() }}</div>
        @endif
        <form method="get" action="{{ route('workshop.production') }}#history" class="ws-history-filters" role="search" aria-label="تصفية سجل أوامر الإنتاج">
            <label>من تاريخ
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </label>
            <label>إلى تاريخ
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </label>
            <label>المنتج
                <select name="product_id">
                    <option value="">كل المنتجات</option>
                    @foreach($historyProducts as $id => $name)
                        <option value="{{ $id }}" @selected(($filters['product_id'] ?? '') == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit"><i class="mdi mdi-magnify" aria-hidden="true"></i> بحث</button>
            <a class="ws-button ghost" href="{{ route('workshop.production') }}#history"><i class="mdi mdi-filter-remove-outline" aria-hidden="true"></i> مسح الفلاتر</a>
        </form>
        @forelse($batches as $batch)
            <div class="entry ws-row ws-batch-row">
                <bdi class="tag ghost">#{{ $batch->id }}</bdi>
                <b>{{ $batch->label }}</b>
                @if(in_array($batch->origin, ['auto_cut','order_cut']))<span class="tag ghost">قص تلقائي</span>@endif
                <strong>{{ $batch->quantity }} قطعة</strong>
                <small dir="ltr">{{ $batch->created_at }}</small>
            </div>
        @empty
            <p>{{ $filters ? 'لا توجد أوامر إنتاج تطابق الفلاتر.' : 'لا توجد أوامر بعد.' }}</p>
        @endforelse
        @include('inventory_sashes.workshop.pages',['pages'=>$batches])
    </section>
</div>
@if($p['admin'])
    <details class="panel stack"><summary>توقيت المراحل وشروط التنفيذ</summary>
        @if(config('workshop.self_service', true))
            <p>تُحجز القطع السادة المطابقة للأقدم أولًا. يستخدم الخيّاط المخيط الجاهز ويخيط الباقي من المقصوص، ويُفتح أمر قص للنقص فقط. تحتفظ الطلبات الموجودة بمراحلها وشروطها.</p>
        @else
        <p>رتّب مراحل المخزون قبل مراحل التخصيص. توقيت كل مرحلة مشترك بين المنتجات. تحتفظ الأوامر الموجودة بمسارها عند الإنشاء.</p>
        @foreach($stages as $stage)
            <form method="post" action="{{ route('workshop.stage',$stage->id) }}" class="entry fields">@csrf
                <b>{{ $stage->name_ar }}</b>
                <select name="per_order" aria-label="التوقيت">
                    <option value="0">إنتاج للمخزون</option><option value="1" @selected($stage->per_order)>بعد حجز القطعة لطلب الزبون</option>
                </select>
                <button class="ghost">حفظ التوقيت</button>
            </form>
        @endforeach
        @endif
        <h3>تنفيذ مرحلة لمواصفة محددة فقط</h3>
        @foreach($products as $product)
            @continue(!$product->optionGroups->contains('display','choice'))
            <details class="nest"><summary>{{ $product->name }}</summary>
                @foreach($steps->get($product->id,[]) as $step)
                    <form method="post" action="{{ route('workshop.condition') }}" class="entry fields">@csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="stage_id" value="{{ $step->stage_id }}">
                        <b>{{ $stages[$step->stage_id]->name_ar }}</b>
                        <select name="option_id" aria-label="شرط المرحلة"><option value="">جميع المواصفات</option>
                            @foreach($product->optionGroups->where('display','choice') as $group)
                                @foreach($group->values as $value)
                                    <option value="{{ $value->id }}" @selected(($conditions[$product->id][$step->stage_id]->option_id ?? null)===$value->id)>{{ $group->name }} · {{ $value->name }}</option>
                                @endforeach
                            @endforeach
                        </select>
                        <button class="ghost">حفظ الشرط</button>
                    </form>
                @endforeach
            </details>
        @endforeach
    </details>
@endif
@endsection
@push('scripts')
<script>
(() => {
    const tabs = document.querySelector('.ws-production-tabs');
    const {date_from: from, date_to: to} = document.querySelector('.ws-history-filters').elements;
    function checkRange() {
        to.setCustomValidity(from.value && to.value && to.value < from.value
            ? 'تاريخ النهاية لازم يكون نفس تاريخ البداية أو بعده.' : '');
    }
    from.addEventListener('input', checkRange);
    to.addEventListener('input', checkRange);
    checkRange();

    function openTab() {
        if (location.hash === '#new') {
            location.replace(@js(route('workshop.production.new')));
            return;
        }
        const showHistory = location.hash === '#history' || (!location.hash && @js((bool) $filters || $batches->currentPage() > 1));
        const id = showHistory ? 'history-tab' : location.hash === '#needs' ? 'needs-tab' : 'flow-tab';
        bootstrap.Tab.getOrCreateInstance(document.getElementById(id)).show();
    }
    openTab();
    window.addEventListener('hashchange', openTab);
    tabs.addEventListener('shown.bs.tab', event => {
        history.replaceState(null, '', event.target.hash);
    });
})();
</script>
@endpush
