@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'طلبات المشغل')
@section('actions')
    @if($p['sales'])
        <a class="ws-button" href="{{ route('workshop.order.new') }}"><i class="mdi mdi-plus" aria-hidden="true"></i> إدخال طلب زبون</a>
    @endif
@endsection
@section('workshop_content')
<section class="stack">
    <form method="get" action="{{ route('workshop.orders') }}" class="ws-order-filters" role="search" aria-label="تصفية الطلبات">
        @if($errors->orderFilters->any())
            <div role="alert" class="notice warn">{{ $errors->orderFilters->first() }}</div>
        @endif
        @if($filters['discount_code_id'])
            <input type="hidden" name="discount_code_id" value="{{ $filters['discount_code_id'] }}">
            <a class="ws-button ghost" href="{{ request()->fullUrlWithoutQuery(['discount_code_id','page']) }}">
                إلغاء التصفية بالكود المحدد من صفحة الخصومات <i class="mdi mdi-close" aria-hidden="true"></i>
            </a>
        @endif
        <div class="ws-filter-fields">
            <label>المنتج
                <select name="product_id">
                    <option value="">كل المنتجات</option>
                    @foreach($filterProducts as $id => $name)
                        <option value="{{ $id }}" @selected($filters['product_id'] == $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>حالة الطلب
                <select name="order_status">
                    <option value="">كل الحالات</option>
                    @foreach(\App\Services\InventorySashes\WorkshopOrderStatus::options() as $key => $config)
                        <option value="{{ $key }}" @selected($filters['order_status'] === $key)>{{ $config['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>تقدّم التجهيز
                <select name="status">
                    <option value="">كل المراحل</option>
                    @foreach(__('workshop.progress') as $key => $label)
                        <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>رقم الطلب
                <input type="search" inputmode="numeric" name="number" value="{{ $filters['number'] }}" placeholder="مثلاً 123">
            </label>
            <label>اسم العميل
                <input type="search" name="customer" value="{{ $filters['customer'] }}" placeholder="الاسم أو جزء منه">
            </label>
            <label>رقم الهاتف
                <input type="tel" name="phone" dir="ltr" value="{{ $filters['phone'] }}" placeholder="07XXXXXXXX">
            </label>
            <label>كود الخصم أو المجموعة
                <input type="search" name="code" list="ws-order-codes" value="{{ $filters['code'] }}" placeholder="اكتب أو اختر كودًا" autocomplete="off">
                <datalist id="ws-order-codes">
                    @foreach($codes as $code)
                        <option value="{{ $code }}"></option>
                    @endforeach
                </datalist>
            </label>
        </div>
        <div class="ws-filter-period">
            <label>الموظف الذي أدخل الطلب
                <select name="created_by">
                    <option value="">كل الموظفين والمتجر</option>
                    @foreach($creators as $creator)
                        @php($source = (string) ($creator->created_by ?? 'web'))
                        <option value="{{ $source }}" @selected($filters['created_by'] === $source)>{{ $creator->name ?? 'المتجر الإلكتروني' }}</option>
                    @endforeach
                </select>
            </label>
            <label>من تاريخ
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}">
            </label>
            <label>إلى تاريخ
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}">
            </label>
            <label>بحث سريع
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ __('workshop.lookup') }}">
            </label>
        </div>
        <div class="ws-row ws-filter-actions">
            <h2>{{ $hasFilters ? 'نتائج البحث' : 'كل الطلبات' }} · {{ $orders->total() }}</h2>
            <label class="ws-page-size">عرض
                <select name="per_page" aria-label="عدد الطلبات في الصفحة">
                    @foreach($pageSizes as $size)
                        <option value="{{ $size }}" @selected($orders->perPage() === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="push"><i class="mdi mdi-magnify" aria-hidden="true"></i> بحث</button>
            <a class="ws-button ghost" href="{{ route('workshop.orders') }}"><i class="mdi mdi-filter-remove-outline" aria-hidden="true"></i> مسح الفلاتر</a>
            <button type="submit" class="ws-excel" formaction="{{ route('workshop.orders.export') }}" title="تصدير جميع الطلبات المطابقة من كل الصفحات">
                <i class="mdi mdi-file-excel-outline" aria-hidden="true"></i> تصدير Excel
            </button>
        </div>
    </form>
    <script>
        (() => {
            const {date_from: from, date_to: to} = document.querySelector('.ws-order-filters').elements;
            function checkRange() {
                to.setCustomValidity(from.value && to.value && to.value < from.value
                    ? 'تاريخ النهاية لازم يكون نفس تاريخ البداية أو بعده.' : '');
            }
            from.addEventListener('input', checkRange);
            to.addEventListener('input', checkRange);
            checkRange();
        })();
    </script>
    @forelse($orders as $order)
        <div class="entry ws-row ws-order-row">
            <div class="ws-order-info">
                <a href="{{ route('workshop.order',$order->id) }}">طلب #{{ $order->id }} · {{ $order->customer }}</a>
                @if($p['follow'] || $p['dispatch'] || $order->created_by === auth()->id())
                    <div><bdi dir="ltr">{{ $order->phone }}</bdi> · {{ \App\Services\InventorySashes\WorkshopDelivery::placeLabel($order) }}</div>
                @endif
                @if($order->order_set_id)<span class="tag">الطلب الرئيسي #{{ $order->order_set_id }}</span>@endif
                @if($order->deposit_cents !== null)<span class="tag">العربون {{ $order->deposit_paid ? 'مدفوع' : 'غير مدفوع' }}</span>@endif
                <p>أدخله {{ $order->creator ?? 'المتجر الإلكتروني' }} · {{ $order->created_at }}</p>
            </div>
            @if($order->coupon)
                @include('inventory_sashes.workshop.discount-badge', ['discount' => $discountsByOrder[$order->id] ?? null])
            @endif
            @if($order->shipment_id)
                @include('inventory_sashes.workshop.shipment-badge', ['shipmentId' => $order->shipment_id])
            @endif
            <div class="ws-order-progress">
                <strong>{{ $orderProducts->get($order->id) }}</strong>
                <div>{{ $order->quantity }} قطعة · مكتمل الإنتاج {{ $order->ready }} · تم جمع {{ $order->picked }}</div>
                @if($order->status !== $order->progress)
                    <small>{{ __('workshop.progress.'.$order->progress) }}</small>
                @endif
            </div>
            @include('inventory_sashes.workshop.order-state')
            <a class="ws-button ghost" href="{{ route('workshop.order',$order->id) }}">عرض الطلب</a>
        </div>
    @empty<p>لا توجد طلبات مطابقة.</p>@endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$orders])
</section>
@endsection
