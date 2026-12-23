@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $prefill ? 'أمر إنتاج لتغطية النقص' : 'أمر إنتاج جديد')
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop-production.css') }}?v={{ filemtime(public_path('assets/css/workshop-production.css')) }}">
@endpush
@section('actions')
    <a class="ws-button ghost" href="{{ route('workshop.production') }}"><i class="mdi mdi-arrow-right" aria-hidden="true"></i> رجوع للإنتاج والاحتياج</a>
    <a href="{{ route('workshop.production') }}#history">سجل الأوامر</a>
@endsection
@section('workshop_content')
<section class="stack ws-production-form">
    @if(config('workshop.self_service', true))
        <div class="ws-row">
            <h2>قص للمخزون</h2>
            <a class="ws-button ghost push" href="{{ route('workshop.season') }}">تجهيز للمخزون بعد الخياطة أو مرحلة أخرى</a>
        </div>
        @if($products->isEmpty())<p>لم يُحدَّد التخزين بعد القص لأي منتج. اختر مرحلة التخزين من تبويب المراحل في المنتج.</p>@endif
    @else
        <h2>المنتج والكمية</h2>
    @endif
    @if($prefill)
        <div class="ws-row nest">
            @if($orderLine)<a href="{{ route('workshop.order', $prefill['line']->order_id) }}">طلب #{{ $prefill['line']->order_id }}</a>@endif
            <strong>{{ $prefill['line']->label }}</strong>
            <span class="tag danger">{{ $prefill['missing'] }} قطعة ناقصة</span>
            @if($p['admin'])<a href="{{ route('workshop.inventory.new', ['line' => $prefill['line']->id]) }}">تسجيل رصيد موجود على الرف</a>@endif
            @if($prefill['missing'] > 10000)<span>الحد الأعلى للأمر الواحد 10,000 قطعة.</span>@endif
            <a class="push" href="{{ route('workshop.production.new') }}">بدء أمر فارغ</a>
        </div>
        @if($orderLine && $prefill['earlier'])
            <div class="notice warn">تُحجز القطع حسب أسبقية الطلب. الكمية المقترحة تشمل {{ $prefill['earlier'] }} قطعة لبنود أسبق بنفس المواصفات و{{ $prefill['missing'] - $prefill['earlier'] }} لهذا البند.</div>
        @endif
    @elseif($orderLine)
        <div class="notice">لم يعد هذا الطلب يحتاج إلى إنتاج إضافي. <a href="{{ route('workshop.production') }}">راجع الاحتياج الحالي</a></div>
    @elseif(request()->filled('line'))
        <div class="notice warn">لم يعد هناك نقص مسجّل لهذا الصنف. <a href="{{ route('workshop.production') }}">راجع الاحتياج الحالي</a></div>
    @endif
    @if((!$orderLine || $prefill) && $products->isNotEmpty())
        <form method="post" action="{{ route('workshop.batch') }}" class="stack">
            @csrf
            @if($orderLine)<input type="hidden" name="order_line" value="{{ $orderLine }}">@endif
            <input type="hidden" name="submission" value="{{ old('submission',Str::uuid()) }}">
            @include('inventory_sashes.workshop.products',['sale'=>false])
            <div class="ws-row">
                @if(config('workshop.self_service', true))
                    <p>تُخصم مواد القص عند إنهاء الشغل وتُحجز الكمية للطلبات الأقدم أولًا.</p>
                    <button class="push">إنشاء أمر قص</button>
                @else
                <p>تُخصم المواد من المخزون عند اعتماد الكمية المنجزة في كل مرحلة.</p>
                <button class="push">إنشاء الأمر وتوزيع العمل <i class="mdi mdi-arrow-left" aria-hidden="true"></i></button>
                @endif
            </div>
        </form>
    @endif
</section>
@endsection
