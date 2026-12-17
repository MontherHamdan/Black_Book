@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'طلبات المشغل')
@section('workshop_content')
@if($p['sales'])
<details id="create" class="panel" @if($errors->any() || (!$orders->count() && !$search && !$status)) open @endif>
    <summary>+ إدخال طلب زبون</summary>
    <form method="post" class="stack" enctype="multipart/form-data" action="{{ route('workshop.order.create') }}">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission',Str::uuid()) }}">
        <div class="fields">
            <label>اسم الزبون<input name="customer" required maxlength="255" value="{{ old('customer') }}"></label>
            <label>رقم التواصل<input type="tel" name="phone" required maxlength="40" value="{{ old('phone') }}"></label>
            <label>كود الخصم أو المجموعة<input name="code" maxlength="255" value="{{ old('code') }}" placeholder="اختياري"></label>
        </div>
        @include('inventory_sashes.workshop.delivery-fields')
        <p>أضف بندًا مستقلًا لكل اسم أو تصميم مختلف. الكمية ضمن البند تتشارك نفس التفاصيل.</p>
        @include('inventory_sashes.workshop.products',['sale'=>true])
        <div class="entry ws-row">
            <small>يُسجّل الطلب باسم {{ auth()->user()->name }} فور الحفظ.</small>
            <button class="push">إنشاء الطلب</button>
        </div>
    </form>
</details>
<script>
const openForm = () => { if (location.hash === '#create') document.getElementById('create').open = true; };
openForm();
window.addEventListener('hashchange',openForm);
</script>
@endif
<section class="stack">
    <form method="get" class="fields">
        @if($couponId)<input type="hidden" name="discount_code_id" value="{{ $couponId }}">@endif
        <label>البحث عن طلب<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('workshop.lookup') }}"></label>
        <label>حالة الطلب<select name="status">
            <option value="">كل الحالات</option>
            @foreach(__('workshop.progress') as $key=>$label)
                <option value="{{ $key }}" @selected($status===$key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <button>بحث</button>
        @if($search !== '' || $status || $couponId)<a class="ws-button ghost" href="{{ route('workshop.orders') }}">كل الطلبات</a>@endif
    </form>
    <h2>{{ __('workshop.progress')[$status] ?? 'كل الطلبات' }} · {{ $orders->total() }}</h2>
    @forelse($orders as $order)
        <div class="entry ws-row">
            <div><a href="{{ route('workshop.order',$order->id) }}">طلب #{{ $order->id }} · {{ $order->customer }}</a>
            <p>أدخله {{ $order->creator ?? 'المتجر الإلكتروني' }} · {{ $order->created_at }}</p></div>
            @if($order->coupon)
                @include('inventory_sashes.workshop.discount-badge', ['discount' => $discountsByOrder[$order->id] ?? null])
            @endif
            @if($order->shipment_id)<span class="tag">دفعة #{{ $order->shipment_id }}</span>@endif
            <span class="push">{{ $order->quantity }} قطعة · مكتمل الإنتاج {{ $order->ready }} · تم جمع {{ $order->picked }}</span>
            <span @class(['tag', 'warn'=>$order->progress === 'preparing'])>{{ __('workshop.progress.'.$order->progress) }}</span>
            <a class="ws-button ghost" href="{{ route('workshop.order',$order->id) }}">عرض الطلب</a>
        </div>
    @empty<p>لا توجد طلبات مطابقة.</p>@endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$orders])
</section>
@endsection
