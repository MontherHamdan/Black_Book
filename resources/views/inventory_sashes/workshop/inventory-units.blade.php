@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'القطع وسجل حركتها')
@section('actions')
    <a href="{{ route('workshop.inventory') }}">رجوع لمخزون المنتجات</a>
@endsection
@section('workshop_content')
<section class="stack">
    <h2>{{ $profile->label ?? $units->first()->label }}</h2>
    <p>اضغط على رقم القطعة لعرض مراحلها ومواقعها السابقة. يشمل السجل القطع التي جُمعت أو سُحبت بالجرد.</p>
    @foreach($units as $unit)
        <details class="entry">
            <summary>
                قطعة <bdi>#{{ $unit->id }}</bdi> ·
                @if($unit->withdrawal_id) مسحوبة بالجرد
                @elseif($unit->stock_pick)
                    جاهزة لتجهيز الكيس
                    @include('inventory_sashes.workshop.inventory-place', ['place'=>$places->get($unit->location_id)])
                @elseif($unit->sewing_run_id && !$unit->order_id)
                    أمر خياطة #{{ $unit->sewing_run_id }} · {{ $unit->sewn_label }} · {{ $unit->stage_id ? 'قيد التجهيز' : 'مخيط بالمخزون' }}
                    @include('inventory_sashes.workshop.inventory-place', ['place'=>$places->get($unit->location_id)])
                @elseif($unit->bag_id) كيس #{{ $unit->bag_id }} · بانتظار البدء بمرحلة {{ $unit->name_ar }}
                @elseif($unit->dispatched_at) خرجت للتوصيل
                @elseif($unit->picked_at) تم تجميعها
                @else
                    {{ $unit->name_ar ?: ($unit->order_id ? 'بانتظار التجميع' : 'متاحة للحجز') }} ·
                    @include('inventory_sashes.workshop.inventory-place', ['place'=>$places->get($unit->location_id)])
                @endif
                @if($unit->order_id) · للطلب <bdi>#{{ $unit->order_id }}</bdi>@endif
            </summary>
            <ol>
                @if($unit->blank_label)<li>{{ $unit->blank_label }}</li>@endif
                <li><bdi>{{ $unit->created_at }}</bdi> ·
                    @if($unit->kind)
                        {{ $unit->kind === 'opening' ? 'رصيد افتتاحي' : 'زيادة بالجرد' }} ·
                        @include('inventory_sashes.workshop.inventory-place', ['place'=>$places->get($unit->initial_location)])
                    @else أمر إنتاج <bdi>#{{ $unit->batch_id }}</bdi>@endif
                </li>
                @foreach($steps[$unit->id] ?? [] as $step)
                    <li><bdi>{{ $step->forwarded_at ?? $step->reviewed_at }}</bdi> ·
                        @if(!$step->reviewed_by && !$step->forwarded_at)
                            أنهى {{ $step->worker }} مرحلة {{ $step->name_ar }}
                        @else
                            {{ $step->forwarded_at ? 'انتقلت من التخطيط إلى التطريز' : 'اعتماد '.$step->name_ar }} ·
                            @include('inventory_sashes.workshop.inventory-place', ['place'=>$places->get($step->location_id)])
                        @endif
                    </li>
                @endforeach
                @if($unit->removed_at)<li><bdi>{{ $unit->removed_at }}</bdi> · سُحبت بالجرد</li>@endif
                @if($unit->picked_at)<li><bdi>{{ $unit->picked_at }}</bdi> · جُمعت للطلب</li>@endif
                @if($unit->dispatched_at)<li><bdi>{{ $unit->dispatched_at }}</bdi> · خرجت للتوصيل</li>@endif
            </ol>
            @if($unit->order_id)<a href="{{ route('workshop.order', $unit->order_id) }}">عرض الطلب <bdi>#{{ $unit->order_id }}</bdi></a>@endif
        </details>
    @endforeach
    @include('inventory_sashes.workshop.pages', ['pages'=>$units])
</section>
@endsection
