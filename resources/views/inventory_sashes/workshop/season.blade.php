@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'أمر خياطة للمخزون')
@section('actions')
    <a href="{{ route('workshop.inventory') }}">مخزون المنتجات</a>
@endsection
@section('workshop_content')
<section class="ws-production-form stack">
    <h2>تجهيز قطع سادة للموسم</h2>
    <p>اختر مواصفات القطع بعد الخياطة. للمنتجات التي تبدأ بالقص تُحجز الكمية من المقصوص المتبقي بعد طلبات الزبائن.</p>
    <form method="post" action="{{ route('workshop.season.store') }}" class="stack">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission', Str::uuid()) }}">
        @include('inventory_sashes.workshop.products', ['sale'=>false, 'opening'=>true, 'season'=>true, 'prefill'=>null])
        <div><button>إنشاء أمر الخياطة</button></div>
    </form>
</section>
@endsection
