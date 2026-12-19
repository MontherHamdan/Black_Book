@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الإنتاج والاحتياج')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-production.css') }}?v={{ filemtime(public_path('assets/css/workshop-production.css')) }}">
@endpush
@section('actions')
    <a class="ws-button" href="{{ route('workshop.production.new') }}"><i class="mdi mdi-plus" aria-hidden="true"></i> أمر إنتاج جديد</a>
    <a href="{{ route('workshop.inventory') }}"><i class="mdi mdi-package-variant-closed" aria-hidden="true"></i> مخزون المنتجات</a>
    @if($p['admin'])<a href="{{ route('inventory-sashes.products.index') }}">المنتجات واستهلاك المواد</a>@endif
@endsection
@section('workshop_content')
<nav class="ws-tabs ws-production-tabs" role="tablist" aria-label="الإنتاج والاحتياج">
    <a id="needs-tab" href="#needs" class="active" role="tab" data-bs-toggle="tab" data-bs-target="#needs-panel"
       aria-controls="needs-panel" aria-selected="true">
        <i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i> احتياج الطلبات
    </a>
    <a id="history-tab" href="#history" role="tab" data-bs-toggle="tab" data-bs-target="#history-panel"
       aria-controls="history-panel" aria-selected="false">
        <i class="mdi mdi-history" aria-hidden="true"></i> سجل الأوامر
    </a>
</nav>
<div class="tab-content">
    @include('inventory_sashes.workshop.production-needs')
    <section id="history-panel" class="tab-pane stack" role="tabpanel" aria-labelledby="history-tab" tabindex="0">
        <h2>سجل أوامر الإنتاج</h2>
        @forelse($batches as $batch)
            <div class="entry ws-row ws-batch-row">
                <bdi class="tag ghost">#{{ $batch->id }}</bdi>
                <b>{{ $batch->label }}</b>
                <strong>{{ $batch->quantity }} قطعة</strong>
                <small dir="ltr">{{ $batch->created_at }}</small>
            </div>
        @empty<p>لا توجد أوامر بعد.</p>@endforelse
        @include('inventory_sashes.workshop.pages',['pages'=>$batches])
    </section>
</div>
@if($p['admin'])
    <details class="panel stack"><summary>توقيت المراحل وشروط التنفيذ</summary>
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
    function openTab() {
        if (location.hash === '#new') {
            location.replace(@js(route('workshop.production.new')));
            return;
        }
        const id = location.hash === '#history' ? 'history-tab' : 'needs-tab';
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
