@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', isset($order) ? 'تعديل الطلب #'.$order->id : 'إدخال طلب جديد')
@section('actions')
    <a class="ws-button ghost" href="{{ isset($order) ? route('workshop.order', $order->id) : route('workshop.orders') }}">{{ isset($order) ? 'رجوع للطلب' : 'رجوع للطلبات' }}</a>
@endsection
@section('workshop_content')
@if($products->isEmpty())
    <div class="notice warn">لا توجد منتجات مفعّلة حاليًا.</div>
@else
    <form class="ws-new-order" method="post" action="{{ isset($order) ? route('workshop.order.update', $order->id) : route('workshop.order.create') }}" enctype="multipart/form-data">
        @csrf
        @isset($order)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ old('revision', $revision) }}">
            <div class="notice">تُحسب الأسعار حسب الخيارات والأسعار الحالية عند الحفظ. يبقى رقم الطلب وموظف الإدخال وعمولته كما هي.</div>
        @else
            <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @endisset
        <section class="stack">
            <div class="ws-row">
                <h2>بيانات العميل</h2>
                <small class="push"><i class="mdi mdi-pound" aria-hidden="true"></i> {{ isset($order) ? 'طلب رقم '.$order->id : 'يتولّد رقم الطلب تلقائيًا عند الحفظ' }}</small>
            </div>
            <div class="fields">
                <label>رقم الهاتف<input name="phone" type="tel" dir="ltr" autocomplete="tel" required maxlength="40" value="{{ old('phone', $order->phone ?? '') }}" placeholder="07XXXXXXXX"></label>
                <label>اسم العميل<input name="customer" required maxlength="255" autocomplete="name" value="{{ old('customer', $order->customer ?? '') }}" placeholder="الاسم الكامل"></label>
                <label>كود الخصم أو المجموعة<input name="code" @isset($order) data-order="{{ $order->id }}" @endisset data-url="{{ route('workshop.order.discount') }}" aria-describedby="code-feedback" maxlength="255" autocomplete="off" value="{{ old('code', $order->coupon ?? '') }}" placeholder="اختياري"></label>
            </div>
            @isset($order)
                <div class="fields">
                    <label>البريد الإلكتروني<input type="email" name="email" dir="ltr" maxlength="255" value="{{ old('email', $order->email) }}"></label>
                    <label>بيانات الطالب<input name="student" maxlength="255" value="{{ old('student', $order->student) }}"></label>
                </div>
            @endisset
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
            @isset($order)
                <a href="{{ route('workshop.order', $order->id) }}">إلغاء التعديل</a>
            @else
                <small>سيُسجّل الطلب باسم {{ auth()->user()->name }}</small>
            @endisset
            <button type="submit" class="push"><i class="mdi mdi-check" aria-hidden="true"></i> {{ isset($order) ? 'حفظ التعديلات' : 'حفظ الطلب' }}</button>
        </div>
    </form>
    <script src="{{ asset('js/workshop-order.js') }}?v={{ filemtime(public_path('js/workshop-order.js')) }}" defer></script>
@endif
@endsection
