@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'إدخال طلب جديد')
@section('actions')
    <a class="ws-button ghost" href="{{ route('workshop.orders') }}">رجوع للطلبات</a>
@endsection
@section('workshop_content')
@if($products->isEmpty())
    <div class="notice warn">لا توجد منتجات مفعّلة حاليًا.</div>
@else
    <form class="ws-new-order" method="post" action="{{ route('workshop.order.create') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        <section class="stack">
            <div class="ws-row">
                <h2>بيانات العميل</h2>
                <small class="push"><i class="mdi mdi-pound" aria-hidden="true"></i> يتولّد رقم الطلب تلقائيًا عند الحفظ</small>
            </div>
            <div class="fields">
                <label>رقم الهاتف<input name="phone" type="tel" dir="ltr" autocomplete="tel" required maxlength="40" value="{{ old('phone') }}" placeholder="07XXXXXXXX"></label>
                <label>اسم العميل<input name="customer" required maxlength="255" autocomplete="name" value="{{ old('customer') }}" placeholder="الاسم الكامل"></label>
                <label>كود الخصم أو المجموعة<input name="code" data-url="{{ route('workshop.order.discount') }}" aria-describedby="code-feedback" maxlength="255" autocomplete="off" value="{{ old('code') }}" placeholder="اختياري"></label>
            </div>
            <p id="code-feedback" role="status" hidden></p>
        </section>
        <section class="stack">
            <div class="ws-row">
                <h2>المنتجات وتفاصيلها</h2>
                <span class="tag push" id="order-quantity" aria-live="polite"></span>
            </div>
            @if($errors->any())<p class="notice warn">إذا أرفقت صورًا، اخترها مرة ثانية قبل الحفظ.</p>@endif
            <p>إذا اختلف الاسم أو التصميم، أضف المنتج مرة ثانية بتفاصيله الخاصة.</p>
            @include('inventory_sashes.workshop.products', ['sale' => true])
        </section>
        <section class="stack">
            <h2>معلومات التوصيل</h2>
            @include('inventory_sashes.workshop.delivery-fields')
        </section>
        <section class="ws-order-summary" aria-label="ملخص السعر" aria-live="polite" aria-atomic="true">
            <div>المجموع قبل الخصم<strong id="order-subtotal">0.00 د.أ</strong></div>
            <div><span id="discount-label">الخصم</span><strong id="order-discount">0.00 د.أ</strong></div>
            <div>المجموع بعد الخصم<strong id="order-total">0.00 د.أ</strong></div>
            <input type="hidden" name="expected_cents">
        </section>
        <div class="ws-row">
            <small>سيُسجّل الطلب باسم {{ auth()->user()->name }}</small>
            <button type="submit" class="push"><i class="mdi mdi-check" aria-hidden="true"></i> حفظ الطلب</button>
        </div>
    </form>
    <script src="{{ asset('js/workshop-order.js') }}?v={{ filemtime(public_path('js/workshop-order.js')) }}" defer></script>
@endif
@endsection
