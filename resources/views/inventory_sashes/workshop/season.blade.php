@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'أمر تجهيز للمخزون')
@section('actions')
    <a href="{{ route('workshop.inventory') }}">مخزون المنتجات</a>
@endsection
@section('workshop_content')
<section class="ws-production-form stack">
    <h2>أمر إنتاج قطع سادة للمخزون</h2>
    <p>حدّد المواصفات والكمية ومرحلة التخزين. تنتقل كل دفعة منجزة مباشرة للمرحلة التالية حتى تصل للمخزون.</p>
    <a href="{{ route('workshop.production.new') }}">إنشاء أمر قص للمخزون فقط</a>
    @if($products->isEmpty())
        <p>فعّل التخزين بعد الخياطة أو أي مرحلة سادة أخرى من تبويب المراحل في المنتج.</p>
    @else
    <form method="post" action="{{ route('workshop.season.store') }}" class="stack">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @include('inventory_sashes.workshop.products', ['sale'=>false, 'opening'=>true, 'season'=>true, 'prefill'=>null])
        <label>بدء الإنتاج
            <select name="from_start">
                <option value="1" @selected(old('from_start', '1') === '1')>من أول مرحلة في المنتج</option>
                <option value="0" @selected(old('from_start') === '0')>من المقصوص المتاح إذا كان تخزينه مفعّلًا</option>
            </select>
        </label>
        <div><button>إنشاء أمر الإنتاج</button></div>
    </form>
    @endif
</section>
@endsection
