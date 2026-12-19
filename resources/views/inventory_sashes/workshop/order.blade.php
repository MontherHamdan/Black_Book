@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'تفاصيل الطلب والتجميع')
@section('actions')
    <a href="{{ route('workshop.orders') }}">كل الطلبات</a>
    @if($p['sales'])<a class="ws-button" href="{{ route('workshop.order.new') }}">+ إدخال طلب جديد</a>@endif
@endsection
@section('workshop_content')
<section class="stack">
    <div class="ws-row"><h2>طلب #{{ $order->id }} · {{ $order->customer }}</h2>
        @if($order->dispatched_at)<span class="tag push">خرج للتوصيل {{ $order->dispatched_at }}</span>@endif
    </div>
    @php($destination = json_decode($order->destination ?? '{}'))
    @php($training = $destination->training ?? false)
    @if($training)
        <div class="notice">طلب تدريب · تأكيد التوصيل يسجّل الخروج محليًا فقط ولا يرسل شحنة إلى شركة التوصيل.</div>
    @endif
    @if($p['follow'] || $p['dispatch'] || $order->created_by===auth()->id())
        <div><bdi dir="ltr">{{ $order->phone }}</bdi> · {{ \App\Services\InventorySashes\WorkshopDelivery::placeLabel($order) }} · {{ $order->address }}</div>
    @endif
    <p>أدخله {{ $order->creator ?? 'المتجر الإلكتروني' }} · {{ $order->created_at }}
        @if($p['admin'] || $order->created_by===auth()->id()) · عمولة الإدخال {{ \App\Services\InventorySashes\WorkshopPay::money($order->commission_fils) }} د.أ @endif
    </p>
    @if($order->student)<div>{{ $order->student }}</div>@endif
    @if($order->gifts && $order->gifts !== '[]')
        <div class="notice">أضف الهدايا مع الطلب · {{ collect(json_decode($order->gifts))->pluck('name')->join('، ') }}</div>
    @endif
    @if($order->subtotal_cents !== null)
        <div class="ws-row">
            @include('inventory_sashes.workshop.discount-badge')
            <span>السعر {{ number_format($order->subtotal_cents/100,2) }} · الخصم {{ number_format($order->discount_cents/100,2) }}</span>
            <b>المطلوب {{ number_format(($order->subtotal_cents-$order->discount_cents)/100,2) }} د.أ</b>
        </div>
    @endif
    @if(!$order->is_group && $order->destination && !json_decode($order->destination)->region && ($p['admin'] || $p['dispatch']))
        @php($campus = json_decode($order->destination))
        <div class="notice warn">تأكّد من ربط الجامعة أو الكلية بمنطقة التوصيل. يتم التحقق مجددًا عند الشحن.
            @if($p['admin'])<a href="{{ route($campus->institution_type === 'college' ? 'diplomas.edit' : 'universities.edit',$campus->institution_id) }}">تعديل العنوان</a>@endif
        </div>
    @endif
    @if($order->is_group && !$shipment && !$revision)
        <div class="notice warn">سعر مبدئي بانتظار اعتماد دفعة المجموعة.
            @if($p['admin'])<a href="{{ route('workshop.group',$order->discount_code_id) }}">مراجعة المجموعة</a>@endif
        </div>
    @elseif($members->count())
        @if(!$receiver->region)
            <div class="notice warn">أكمل عنوان الجامعة قبل الشحن.
                @if($p['admin'])<a href="{{ route('universities.edit',$receiver->institution_id) }}">تعديل العنوان</a>@endif
            </div>
        @endif
        <div class="ws-row">
            @if($shipment)
                @include('inventory_sashes.workshop.shipment-badge', ['shipmentId' => $shipment->id])
            @endif
            <h3>{{ $shipment ? '' : 'دفعة المجموعة الحالية · ' }}{{ $members->count() }} طلب · بوليصة واحدة</h3>
        </div>
        <div>التسليم إلى {{ $receiver->name }} · <bdi>{{ $receiver->phone }}</bdi> · {{ $receiver->address }}</div>
        @foreach($members as $member)
            <div class="ws-row entry">
                <a href="{{ route('workshop.order',$member->id) }}">#{{ $member->id }} · {{ $member->customer }}</a>
                <span>تم تجميع {{ $member->picked }} من {{ $member->quantity }}</span>
                <b class="push">{{ number_format(($member->subtotal_cents-$member->discount_cents)/100,2) }} د.أ</b>
            </div>
        @endforeach
        <b>إجمالي تحصيل الدفعة {{ number_format(($members->sum('subtotal_cents')-$members->sum('discount_cents'))/100,2) }} د.أ</b>
        @if(!$order->dispatched_at && $members->contains(fn($m) => $m->progress !== 'dispatch'))
            <div class="notice">يمكن شحن الدفعة بعد تجميع جميع طلباتها.</div>
        @endif
    @endif
    @php($picked = $units->collapse()->whereNotNull('picked_at')->count())
    <div class="ws-row">
        <span class="tag">تم تجميع {{ $picked }} من {{ $lines->sum('quantity') }}</span>
        @if($p['dispatch'] && $order->logestechs_order_id)
            <form class="push" method="post" action="{{ route('workshop.waybill',$order->id) }}" target="_blank">@csrf
                <button>طباعة البوليصة {{ $order->logestechs_order_id }}</button>
            </form>
            @if($p['admin'])
                <form method="post" action="{{ route('workshop.waybill.cancel',$order->id) }}"
                      data-confirm="إلغاء البوليصة {{ $order->logestechs_order_id }} لدى شركة التوصيل {{ $shipment ? 'لكل طلبات الدفعة' : 'لهذا الطلب' }}؟ ستعود الطلبات إلى قائمة الشحن.">
                    @csrf
                    <input type="hidden" name="waybill" value="{{ $order->logestechs_order_id }}">
                    <button class="danger">{{ $shipment ? 'إلغاء بوليصة الدفعة كاملة' : 'إلغاء البوليصة' }}</button>
                </form>
            @endif
        @elseif($p['dispatch'] && !$order->dispatched_at && $picked===$lines->sum('quantity') && (!$order->is_group || ($receiver?->region && $members->isNotEmpty() && $members->every(fn($m) => $m->progress === 'dispatch'))))
            @php($action = $training ? ($order->is_group ? 'تجربة توصيل الدفعة كاملة' : 'تجربة توصيل الطلب') :
                ($order->is_group ? 'إرسال الدفعة كاملة ببوليصة واحدة' : ($order->subtotal_cents !== null ? 'إصدار بوليصة وإرسال الطلب' : 'خرج للتوصيل')))
            <form class="push" method="post" data-confirm="تأكيد {{ $action }}؟" action="{{ route('workshop.dispatch',$order->id) }}">@csrf
                @if($revision)<input type="hidden" name="revision" value="{{ $revision }}">@endif
                <button>{{ $action }}</button>
            </form>
        @endif
    </div>
</section>
@foreach($lines as $line)
    @php($items = $units->get($line->id,collect()))
    <section class="stack">
        <h3>{{ $line->label }} × {{ $line->quantity }}</h3>
        @if($line->unit_cents !== null)
            <p>سعر القطعة مع الإضافات {{ number_format($line->unit_cents/100,2) }} د.أ · مجموع المنتج {{ number_format($line->unit_cents*$line->quantity/100,2) }} د.أ</p>
        @endif
        <div class="copy">{{ $line->details }}</div>
        @if($line->attachment)<a href="{{ route('workshop.file',$line->id) }}" target="_blank" rel="noopener">عرض صورة التنفيذ</a>@endif
        @foreach(json_decode($line?->images ?? '[]') as $index => $image)
            <a href="{{ route('workshop.file',[$line->id,'image'=>$index]) }}" target="_blank" rel="noopener">عرض صورة · {{ $image->label }}</a>
        @endforeach
        @if($line->quantity>$items->count())<div class="notice warn">{{ $line->quantity-$items->count() }} قطعة بانتظار توفر المخزون.</div>@endif
        @foreach($items as $unit)
            <div class="entry ws-row">
                <b>قطعة #{{ $unit->id }}</b>
                @if($unit->picked_at)<span class="tag">جمعها {{ $unit->picker }} · {{ $unit->picked_at }}</span>
                @else
                    <span class="tag">{{ $unit->name_ar ?: 'جاهزة للتجميع' }}</span>
                    @if($unit->worker && ($p['follow'] || $p['supervise'])){{ $unit->worker }}@endif
                    @if($unit->help_id) بانتظار المتابعة @elseif($unit->report_id) بانتظار الاعتماد @endif
                    @if($unit->stand)<b>{{ $unit->stand }} {{ $unit->shelf }}</b>@endif
                    @if($p['collect'] && !$unit->stage_id && !$order->dispatched_at)
                        <form class="push" method="post" action="{{ route('workshop.pick',[$order->id,$unit->id]) }}">@csrf<button>جمعت القطعة</button></form>
                    @endif
                @endif
            </div>
        @endforeach
    </section>
@endforeach
@endsection
