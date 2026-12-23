@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $group->code_name ?: 'تفاصيل المجموعة')
@section('actions')
    @include('inventory_sashes.workshop.discount-badge', ['discount' => $codeDetails])
    <a href="{{ route('workshop.discount-codes.index') }}">كل أكواد الخصم</a>
    <a href="{{ route('workshop.discount-codes.edit', $group) }}">تعديل الكود</a>
@endsection
@section('workshop_content')
<section class="stack">
    <h2>طلبات المجموعة · {{ $pending->count() }} بانتظار الاعتماد</h2>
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
    <div class="table-responsive">
        <table class="table align-middle text-nowrap">
            <thead><tr>
                <th>رقم الطلب</th><th>العميل</th><th>قبل الخصم</th><th>خصم الكتالوج</th><th>المطلوب</th><th>حالة السعر</th>
            </tr></thead>
            <tbody>
                @forelse($orders as $item)
                    <tr>
                        <td><a href="{{ route('workshop.order', $item->id) }}"><bdi>#{{ $item->id }}</bdi></a></td>
                        <td>{{ $item->customer }}</td>
                        <td>{{ number_format($item->subtotal_cents / 100, 2) }}</td>
                        <td>{{ number_format($item->discount_cents / 100, 2) }}</td>
                        <td>{{ number_format(\App\Services\InventorySashes\WorkshopPayment::due($item) / 100, 2) }} د.أ</td>
                        <td>
                            @if($item->agreed_cents !== null) سعر متفق عليه @endif
                            @if($item->deposit_cents) · عربون {{ $item->deposit_paid ? 'مدفوع' : 'غير مدفوع' }} @endif
                            @if($item->shipment_id || $item->dispatched_at)
                                مثبّت
                                @if($item->shipment_id)
                                    @include('inventory_sashes.workshop.shipment-badge', ['shipmentId' => $item->shipment_id])
                                @endif
                            @else
                                مبدئي
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">لا توجد طلبات ملابس لهذه المجموعة بعد.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr>
                <th colspan="4">المجموع المطلوب لكل الطلبات</th>
                <th colspan="2">{{ number_format($orders->sum(fn($item) => \App\Services\InventorySashes\WorkshopPayment::due($item)) / 100, 2) }} د.أ</th>
            </tr></tfoot>
        </table>
    </div>
    @if($pending->count())
        <form class="ws-row" method="post" action="{{ route('workshop.group.approve',$group->id) }}"
              data-confirm="تثبيت الأسعار والعنوان لهذه الدفعة؟ أي طلب لاحق سيدخل في دفعة جديدة.">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <b>التحصيل عند الاستلام للدفعة الجديدة {{ number_format($pending->sum(fn($item) => \App\Services\InventorySashes\WorkshopPayment::due($item))/100,2) }} د.أ</b>
            <button @disabled(!$destination['region']) class="push">اعتماد الدفعة وتثبيت الأسعار</button>
        </form>
    @endif
</section>
<section class="stack">
    <h2>الدفعات المعتمدة</h2>
    @forelse($shipments as $batch)
        <div class="entry ws-row">
            @include('inventory_sashes.workshop.shipment-badge', ['shipmentId' => $batch->id])
            <div><b>{{ $batch->qty }} طلب · {{ number_format($batch->total/100,2) }} د.أ</b>
                <p>{{ $batch->plan }} · {{ $batch->approved_at }} · {{ $batch->waybill ? 'بوليصة '.$batch->waybill : ($batch->dispatched_at ? 'خرجت للتوصيل التجريبي' : 'بانتظار الشحن') }}</p>
            </div>
            <a class="ws-button push" href="{{ route('workshop.order',$batch->first_order) }}">التجميع والتوصيل</a>
        </div>
    @empty<p>لا توجد دفعات معتمدة بعد.</p>@endforelse
</section>
<section class="stack">
    <h2>آخر تغييرات الأسعار</h2>
    @forelse($events as $event)
        <details class="entry">
            <summary>
                <bdi>{{ $event->created_at }}</bdi> · {{ $event->shipment_id ? 'تثبيت أسعار الدفعة رقم '.$event->shipment_id : 'إعادة حساب' }}
                · {{ $event->active_count }} طلب على الكود · خصم {{ number_format($event->discount_cents / 100, 2) }} د.أ
            </summary>
            @if($event->shipment_id)
                @include('inventory_sashes.workshop.shipment-badge', ['shipmentId' => $event->shipment_id])
            @else
                @foreach(json_decode($event->changes, true) as $id => $change)
                    <div>
                        <a href="{{ route('workshop.order', $id) }}">طلب <bdi>#{{ $id }}</bdi></a>
                        · من {{ number_format($change['before'] / 100, 2) }} إلى {{ number_format($change['after'] / 100, 2) }} د.أ
                    </div>
                @endforeach
            @endif
        </details>
    @empty
        <p>لا توجد تغييرات مسجّلة بعد.</p>
    @endforelse
</section>
@endsection
