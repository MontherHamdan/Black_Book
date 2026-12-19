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
    <h2>المنتج والكمية</h2>
    @if($prefill)
        <div class="ws-row nest">
            <strong>{{ $prefill['line']->label }}</strong>
            <span class="tag danger">{{ $prefill['missing'] }} قطعة ناقصة</span>
            @if($p['admin'])<a href="{{ route('workshop.inventory.new', ['line' => $prefill['line']->id]) }}">تسجيل رصيد موجود على الرف</a>@endif
            @if($prefill['missing'] > 10000)<span>الحد الأعلى للأمر الواحد 10,000 قطعة.</span>@endif
            <a class="push" href="{{ route('workshop.production.new') }}">بدء أمر فارغ</a>
        </div>
    @elseif(request()->filled('line'))
        <div class="notice warn">لم يعد هناك نقص مسجّل لهذا الصنف. <a href="{{ route('workshop.production') }}">راجع الاحتياج الحالي</a></div>
    @endif
    <form method="post" action="{{ route('workshop.batch') }}" class="stack">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission',Str::uuid()) }}">
        @include('inventory_sashes.workshop.products',['sale'=>false])
        <div class="ws-row">
            <p>تُخصم المواد من المخزون عند اعتماد الكمية المنجزة في كل مرحلة.</p>
            <button class="push">إنشاء الأمر وتوزيع العمل <i class="mdi mdi-arrow-left" aria-hidden="true"></i></button>
        </div>
    </form>
</section>
@endsection
