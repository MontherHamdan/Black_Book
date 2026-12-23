@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'أمر تجهيز للمخزون')
@section('actions')
    <a href="{{ route('workshop.inventory') }}">مخزون المنتجات</a>
@endsection
@section('workshop_content')
<section class="ws-production-form stack">
    <h2>تجهيز قطع سادة للموسم</h2>
    <p>اختر المرحلة التي تدخل القطع بعدها إلى المخزون. إذا كان التخزين بعد القص مفعّلًا، تُسحب القطع من المقصوص المتاح بعد حجز طلبات الزبائن. وإلا يبدأ التجهيز من أول مرحلة.</p>
    <a href="{{ route('workshop.production.new') }}">إنشاء أمر قص للمخزون فقط</a>
    @if($products->isEmpty())
        <p>فعّل التخزين بعد الخياطة أو أي مرحلة سادة أخرى من تبويب المراحل في المنتج.</p>
    @else
    <form method="post" action="{{ route('workshop.season.store') }}" class="stack">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @include('inventory_sashes.workshop.products', ['sale'=>false, 'opening'=>true, 'season'=>true, 'prefill'=>null])
        <div><button>إنشاء أمر التجهيز</button></div>
    </form>
    @endif
</section>
@endsection
