@extends('inventory_sashes.workshop.layout')
@php
    $p = request()->attributes->get('workshop');
    $contact = $p['follow'] || $p['dispatch'] || $order->created_by === auth()->id();
    $destination = json_decode($order->destination ?? '{}');
    $training = $destination->training ?? false;
    $quantity = $lines->sum('quantity');
    $pieces = $units->collapse();
    $picked = $pieces->whereNotNull('picked_at')->count();
    $kinds = $statuses->collapse()->pluck('kind');
    [$state, $tone] = match (true) {
        (bool) $order->dispatched_at => ['خرج للتوصيل', 'done'],
        $picked === $quantity => ['جاهز للتوصيل', 'done'],
        $pieces->whereNull('stage_id')->count() === $quantity => ['جاهز للتجميع', 'done'],
        $kinds->contains('missing') => ['نقص في المخزون', 'missing'],
        $kinds->contains('help') => ['بانتظار المتابعة', 'waiting'],
        $kinds->contains('production') => ['قيد الإنتاج', 'work'],
        default => ['قيد التجهيز', 'work'],
    };
    $money = fn ($cents) => number_format($cents / 100, 2).' د.أ';
@endphp
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-order-details.css') }}?v={{ filemtime(public_path('assets/css/workshop-order-details.css')) }}">
@endpush
@section('workshop_heading')
    <div class="od-heading ws-row">
        <i class="mdi mdi-file-document-outline od-icon" aria-hidden="true"></i>
        <div>
            <div class="ws-row"><h1>تفاصيل الطلب</h1><span class="ghost tag">طلب #{{ $order->id }}</span></div>
            <small><i class="mdi mdi-calendar-blank-outline" aria-hidden="true"></i> <bdi>{{ $order->created_at }}</bdi></small>
        </div>
        @include('inventory_sashes.workshop.order-state')
        <div class="ws-row push">
            <a href="{{ route('workshop.orders') }}">كل الطلبات</a>
            @if($p['sales'])<a class="ws-button ghost" href="{{ route('workshop.order.new') }}">+ إدخال طلب جديد</a>@endif
            @if($canEdit && $editable)
                <a class="ws-button" href="{{ route('workshop.order.edit', $order->id) }}"><i class="mdi mdi-pencil-outline" aria-hidden="true"></i> تعديل الطلب</a>
            @endif
        </div>
    </div>
@endsection
@section('workshop_content')
<div class="od">
    @if($set)
        <section class="stack">
            <div class="ws-row">
                <h2>الطلب الرئيسي #{{ $set->id }} · {{ $set->name }}</h2>
                <span class="tag">{{ $siblings->count() }} طلبات مؤكدة</span>
                <strong class="push">المتبقي للمجموعة {{ $money($siblings->sum(fn($s) => \App\Services\InventorySashes\WorkshopPayment::due($s))) }}</strong>
            </div>
            <p>تأكيد جماعي · {{ $set->confirmed_at }} · {{ $order->creator }}</p>
            @if(isset($set->approved_total_cents))
                @php($confirmedPrices = json_decode($set->confirmed_prices, true))
                <div class="ws-row">
                    <strong>السعر المعتمد للمجموعة عند الإنشاء {{ $money($set->approved_total_cents) }}</strong>
                    @if(array_sum($confirmedPrices) !== $set->approved_total_cents)
                        <span>مجموع الطلبات قبل الاعتماد {{ $money(array_sum($confirmedPrices)) }}</span>
                    @endif
                </div>
            @endif
            <div class="ws-row">
                @foreach($siblings as $sibling)
                    <a class="ws-button {{ $sibling->id === $order->id ? '' : 'ghost' }}" href="{{ route('workshop.order', $sibling->id) }}">
                        #{{ $sibling->id }} · {{ $sibling->customer }} · {{ $money(\App\Services\InventorySashes\WorkshopPayment::due($sibling)) }}
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @if($training)
        <div class="od-training"><i class="mdi mdi-information-outline" aria-hidden="true"></i> طلب تدريب · تأكيد التوصيل يسجّل الخروج محليًا فقط ولا يرسل شحنة إلى شركة التوصيل.</div>
    @endif
    @if($canEdit && !$editable)
        <div class="notice">التعديل مغلق {{ $order->dispatched_at ? 'لخروج الطلب للتوصيل' : 'لاعتماد دفعة الشحن' }}.</div>
    @endif
    @if($assignmentStages->isNotEmpty())
        @include('inventory_sashes.workshop.order-assignments')
    @endif
    <div class="od-grid">
        <div class="od-products">
            @foreach($lines as $line)
                @include('inventory_sashes.workshop.order-product', ['card' => $cards[$line->id], 'items' => $units->get($line->id, collect())])
            @endforeach
        </div>
        <aside>
            <section>
                <h2><i class="mdi mdi-account-outline" aria-hidden="true"></i> بيانات العميل</h2>
                <strong class="od-name">{{ $order->customer }}</strong>
                @if($contact)
                    <div><i class="mdi mdi-phone-outline" aria-hidden="true"></i> <bdi dir="ltr">{{ $order->phone }}</bdi></div>
                    @if($order->second_phone)<div>رقم إضافي · <bdi dir="ltr">{{ $order->second_phone }}</bdi></div>@endif
                    @if($order->email)<div><bdi>{{ $order->email }}</bdi></div>@endif
                @endif
                @if($order->student)<div>{{ $order->student }}</div>@endif
                @if($contact)
                    <div class="od-place">
                        <b><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> مكان التوصيل · {{ \App\Services\InventorySashes\WorkshopDelivery::placeLabel($order) }}</b>
                        <div>{{ $order->address }}</div>
                    </div>
                @endif
            </section>
            <section class="od-invoice">
                <h2><i class="mdi mdi-receipt" aria-hidden="true"></i> ملخص الطلب</h2>
                <div class="od-pair"><span>عدد القطع</span><b>{{ $quantity }}</b></div>
                @foreach($lines as $line)
                    <div class="od-pair">
                        <span>{{ $cards[$line->id]['product']->name }} × {{ $line->quantity }}</span>
                        <b>{{ $line->unit_cents === null ? '—' : $money($line->unit_cents * $line->quantity) }}</b>
                    </div>
                @endforeach
                @if($order->subtotal_cents !== null)
                    <div class="od-pair od-rule"><span>قبل الخصم</span><b>{{ $money($order->subtotal_cents) }}</b></div>
                    <div class="od-pair"><span>الخصم</span><b>{{ $money($order->discount_cents) }}</b></div>
                    @include('inventory_sashes.workshop.discount-badge')
                    @if($order->agreed_cents !== null)
                        <div class="od-pair"><span>حساب النظام بعد الخصم</span><b>{{ $money($order->subtotal_cents - $order->discount_cents) }}</b></div>
                        @if(isset($confirmedPrices[$order->id]) && $confirmedPrices[$order->id] !== $order->agreed_cents)
                            <div class="od-pair"><span>قبل اعتماد سعر المجموعة</span><b>{{ $money($confirmedPrices[$order->id]) }}</b></div>
                        @endif
                        <div class="od-pair"><strong>السعر المتفق عليه</strong><b>{{ $money($order->agreed_cents) }}</b></div>
                    @endif
                    @if($order->deposit_cents !== null)
                        <div class="od-pair"><span>العربون · {{ $order->deposit_paid ? 'مدفوع' : 'غير مدفوع' }}</span><b>{{ $money($order->deposit_cents) }}</b></div>
                    @endif
                    <div class="od-pair od-due"><strong>المطلوب</strong><strong>{{ $money(\App\Services\InventorySashes\WorkshopPayment::due($order)) }}</strong></div>
                @else
                    <p>لم يُسجّل سعر لهذا الطلب.</p>
                @endif
                @if($order->gifts && $order->gifts !== '[]')
                    <div class="notice">أضف الهدايا مع الطلب · {{ collect(json_decode($order->gifts))->pluck('name')->join('، ') }}</div>
                @endif
            </section>
            <section>
                <h2><i class="mdi mdi-clipboard-check-outline" aria-hidden="true"></i> متابعة الطلب</h2>
                <div class="od-pair"><span>أدخله</span><b>{{ $order->creator ?? 'المتجر الإلكتروني' }}</b></div>
                @if($p['admin'] || $order->created_by===auth()->id())
                    <div class="od-pair"><span>عمولة الإدخال</span><b>{{ \App\Services\InventorySashes\WorkshopPay::money($order->commission_fils) }} د.أ</b></div>
                @endif
                <div class="od-pair od-order-state"><span>تقدّم التجهيز</span><strong class="od-status-{{ $tone }}">{{ $state }}</strong></div>
                <div class="od-pair"><span>تم تجميع</span><b>{{ $picked }} من {{ $quantity }}</b></div>
                <progress value="{{ $picked }}" max="{{ $quantity }}" aria-label="تقدم التجميع"></progress>
                @if($p['collect'] && !$order->dispatched_at && $picked < $quantity && $pieces->whereNull('stage_id')->count() === $quantity)
                    <form method="post" action="{{ route('workshop.collect', $order->id) }}" data-confirm="تأكيد تجميع كل القطع المتبقية وخصم السادة من المخزون؟">
                        @csrf
                        <button type="submit"><i class="mdi mdi-check-all"></i> تم تجميع الطلب</button>
                    </form>
                @endif
                @if($order->dispatched_at)<p>خرج للتوصيل {{ $order->dispatched_at }}</p>@endif
            </section>
        </aside>
    </div>
    @include('inventory_sashes.workshop.order-logistics')
    <dialog class="od-zoom" aria-label="معاينة الصورة">
        <form method="dialog" class="ws-row"><b></b><button class="push ghost">إغلاق</button></form>
        <img alt="">
    </dialog>
</div>
<script>
(() => {
    const preview = document.querySelector('.od-zoom');
    document.querySelectorAll('.od-photo').forEach(link => {
        const image = link.querySelector('img');
        const unavailable = () => { link.hidden = true; link.nextElementSibling.hidden = false; };
        image.addEventListener('error', unavailable);
        if (image.complete && !image.naturalWidth) unavailable();
        link.addEventListener('click', event => {
            if (!preview.showModal || event.ctrlKey || event.metaKey) return;
            event.preventDefault();
            preview.querySelector('b').textContent = image.alt;
            preview.querySelector('img').src = link.href;
            preview.querySelector('img').alt = image.alt;
            preview.showModal();
        });
    });
})();
</script>
@endsection
