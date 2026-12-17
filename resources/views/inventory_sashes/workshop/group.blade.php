@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $group->code_name ?: 'تفاصيل المجموعة')
@section('actions')
    @include('inventory_sashes.workshop.discount-badge', ['discount' => $codeDetails])
    <a href="{{ route('workshop.groups') }}">كل المجموعات</a>
@endsection
@section('workshop_content')
<section class="stack">
    <h2>بانتظار الاعتماد · {{ $pending->count() }} طلب</h2>
    <p>إجمالي طلبات الملابس على الكود {{ $count }} · {{ $plan?->title ?? 'بدون شريحة' }} · خصم كل طلب حتى {{ number_format($discount/100,2) }} د.أ</p>
    <div class="notice">التسليم إلى {{ $destination['name'] }} · <bdi>{{ $destination['phone'] }}</bdi> · {{ $destination['address'] }}</div>
    @if($destination['training'] ?? false)
        <div class="notice">مجموعة تدريب · يمكن تجربة الاعتماد والتوصيل دون إرسال شحنة فعلية.</div>
    @endif
    @if(!$destination['region'])
        <div class="notice warn">أكمل المحافظة والمدينة والحي للجامعة قبل اعتماد الشحنة.
            <a class="ws-button ghost" href="{{ route('universities.edit', $destination['institution_id']) }}">تعديل عنوان الجامعة</a>
        </div>
    @endif
    @forelse($pending as $item)
        <div class="entry ws-row">
            <a href="{{ route('workshop.order',$item->id) }}">#{{ $item->id }} · {{ $item->customer }}</a>
            <span>السعر {{ number_format($item->subtotal_cents/100,2) }} · الخصم {{ number_format($item->discount_cents/100,2) }}</span>
            <b class="push">{{ number_format(($item->subtotal_cents-$item->discount_cents)/100,2) }} د.أ</b>
        </div>
    @empty<p>الطلبات الجديدة ستظهر هنا في دفعة مستقلة.</p>@endforelse
    @if($pending->count())
        <form class="ws-row" method="post" action="{{ route('workshop.group.approve',$group->id) }}"
              data-confirm="تثبيت الأسعار والعنوان لهذه الدفعة؟ أي طلب لاحق سيدخل في دفعة جديدة.">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <b>التحصيل عند الاستلام {{ number_format(($pending->sum('subtotal_cents')-$pending->sum('discount_cents'))/100,2) }} د.أ</b>
            <button @disabled(!$destination['region']) class="push">اعتماد الدفعة وتثبيت الأسعار</button>
        </form>
    @endif
</section>
<section class="stack">
    <h2>الدفعات المعتمدة</h2>
    @forelse($shipments as $batch)
        <div class="entry ws-row">
            <div><b>دفعة #{{ $batch->id }} · {{ $batch->qty }} طلب · {{ number_format($batch->total/100,2) }} د.أ</b>
                <p>{{ $batch->plan }} · {{ $batch->approved_at }} · {{ $batch->waybill ? 'بوليصة '.$batch->waybill : ($batch->dispatched_at ? 'خرجت للتوصيل التجريبي' : 'بانتظار الشحن') }}</p>
            </div>
            <a class="ws-button push" href="{{ route('workshop.order',$batch->first_order) }}">التجميع والتوصيل</a>
        </div>
    @empty<p>لا توجد دفعات معتمدة بعد.</p>@endforelse
</section>
@endsection
