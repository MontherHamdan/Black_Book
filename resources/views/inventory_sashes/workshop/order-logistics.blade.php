<section class="stack od-logistics">
    <h2><i class="mdi mdi-truck-outline" aria-hidden="true"></i> التجميع والتوصيل</h2>
    @if(!$order->is_group && $order->destination && !json_decode($order->destination)->region && ($p['admin'] || $p['dispatch']))
        @php($campus = json_decode($order->destination))
        <div class="notice warn">تأكّد من ربط الجامعة أو الكلية بمنطقة التوصيل. يتم التحقق مجددًا عند الشحن.
            @if($p['admin'])<a href="{{ route($campus->institution_type === 'college' ? 'diplomas.edit' : 'universities.edit',$campus->institution_id) }}">تعديل العنوان</a>@endif
        </div>
    @endif
    @if($order->is_group && !$shipment && !$revision)
        <div class="notice warn">{{ $order->agreed_cents === null ? 'سعر مبدئي بانتظار اعتماد دفعة المجموعة.' : 'بانتظار اعتماد شحنة المجموعة بالسعر المتفق عليه.' }}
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
                <b class="push">{{ number_format(\App\Services\InventorySashes\WorkshopPayment::due($member)/100,2) }} د.أ</b>
            </div>
        @endforeach
        <b>إجمالي تحصيل الدفعة {{ number_format($members->sum(fn($member) => \App\Services\InventorySashes\WorkshopPayment::due($member))/100,2) }} د.أ</b>
        @if(!$order->dispatched_at && $members->contains(fn($m) => $m->progress !== 'dispatch'))
            <div class="notice">يمكن شحن الدفعة بعد تجميع جميع طلباتها.</div>
        @endif
    @endif
    <div class="ws-row">
        <span class="tag">تم تجميع {{ $picked }} من {{ $quantity }}</span>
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
