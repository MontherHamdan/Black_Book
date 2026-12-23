@php($statuses = \App\Services\InventorySashes\WorkshopOrderStatus::options())
<div class="ws-row ws-location-count">
    <h2>مواقع قطع الطلبات</h2>
    <span class="tag ghost">عدد الطلبات · {{ $matches->total() }}</span>
</div>
@forelse($matches as $order)
    <section class="ws-located-order">
        <header class="ws-row">
            <h3><a href="{{ route('workshop.order', $order->id) }}">طلب <bdi>#{{ $order->id }}</bdi> · {{ $order->customer }}</a></h3>
            <span class="tag ghost">{{ $statuses[$order->status]['label'] }}</span>
            @if($p['follow'] || $p['dispatch'] || $order->created_by === auth()->id())
                <bdi dir="ltr">{{ $order->phone }}</bdi>
            @endif
            @if(filled($order->coupon))<span>كود الخصم <bdi>{{ $order->coupon }}</bdi></span>@endif
            <a class="push" href="{{ route('workshop.order', $order->id) }}">عرض الطلب <i class="mdi mdi-arrow-left" aria-hidden="true"></i></a>
        </header>
        @foreach($lines->get($order->id, []) as $line)
            <div class="ws-location-line">
                <strong>{{ $line->label }}</strong>
                <div class="ws-location-parts">
                    @if($order->dispatched_at)
                        <div><b>{{ $line->quantity }} قطعة</b><span class="tag">خرجت للتوصيل</span></div>
                    @else
                        @foreach($pieces->get($line->id, []) as $piece)
                            <div>
                                <b>
                                    @if($piece->quantity == 1)
                                        قطعة <bdi>#{{ $piece->first_unit }}</bdi>
                                    @else
                                        {{ $piece->quantity }} قطعة
                                    @endif
                                </b>
                                @if($piece->picked)
                                    <span class="tag">تم تجميعها</span>
                                @else
                                    @if($piece->bag_id)
                                        <span class="tag ghost">كيس #{{ $piece->bag_id }}</span>
                                    @elseif(filled($piece->stand))
                                        <span class="tag">
                                            <i class="mdi mdi-map-marker-outline" aria-hidden="true"></i>
                                            ستاند <bdi>{{ $piece->stand }}</bdi>
                                            @if(filled($piece->shelf))
                                                · رف <bdi>{{ $piece->shelf }}</bdi>
                                            @else
                                                بالكامل
                                            @endif
                                        </span>
                                    @else
                                        <span class="tag warn">لم يُحدّد موقع بعد</span>
                                    @endif
                                    <span>
                                        {{ $piece->stock_pick ? 'تجهيز الكيس' : ($piece->stage ?: 'جاهزة للتجميع') }}
                                        @if($piece->worker) · {{ $piece->worker }} @endif
                                        @if($piece->help_id) · بانتظار رد المتابعة
                                        @elseif($piece->report_id) · بانتظار الاعتماد
                                        @elseif($piece->stage && !$piece->worker) · {{ $piece->self_service ? 'بانتظار البدء بالمرحلة' : 'بانتظار التوزيع' }}
                                        @endif
                                    </span>
                                @endif
                            </div>
                        @endforeach
                        @isset($coverage[$line->id])
                            @php($waiting = $coverage[$line->id])
                            @if($waiting['available'])
                                <div><b>{{ $waiting['available'] }} قطعة</b><span class="tag ghost">متوفرة بانتظار الحجز</span></div>
                            @endif
                            @foreach($waiting['production'] as $stage => $quantity)
                                <div><b>{{ $quantity }} قطعة</b><span class="tag ghost">قيد الإنتاج · {{ $stage }}</span> لم تُحجز للطلب بعد</div>
                            @endforeach
                            @if($waiting['missing'])
                                <div><b>{{ $waiting['missing'] }} قطعة</b><span class="tag warn">غير متوفرة في المخزون</span> تحتاج إلى إنتاج</div>
                            @endif
                        @endisset
                    @endif
                </div>
            </div>
        @endforeach
    </section>
@empty
    <section><p role="status">لا توجد طلبات مطابقة. جرّب اسم الزبون أو رقم الطلب أو الهاتف أو كود الخصم.</p></section>
@endforelse
@include('inventory_sashes.workshop.pages', ['pages' => $matches])
