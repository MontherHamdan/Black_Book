@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'المجموعات والخصومات')
@section('actions')
    <a class="ws-button ghost" href="{{ route('plans.index') }}">خطط الخصم</a>
    <a class="ws-button ghost" href="{{ route('discount-codes.index') }}">إدارة الأكواد</a>
    <a class="ws-button" href="{{ route('discount-codes.create') }}">+ كود جديد</a>
@endsection
@section('workshop_content')
<section class="stack">
    <h2>مجموعات ملابس التخرج</h2>
    <p>كل طالب يسجّل طلبه بكود المجموعة. عند اكتمال العدد، راجع الطلبات واعتمد الدفعة ليخرج الجميع ببوليصة واحدة.</p>
    <p>الأكواد والخطط مشتركة مع الدفاتر. يُحسب عدد طلبات الملابس وخصمها على حدة.</p>
    @forelse($codes as $code)
        <div class="entry ws-row">
            @include('inventory_sashes.workshop.discount-badge', ['discount' => $details[$code->id]])
            <div><h3>{{ $code->code_name }}</h3>
                @if($code->expected_order_count)<p>العدد المتوقع {{ $code->expected_order_count }} طلب</p>@endif
                @if($code->availabilityError())<small>{{ $code->availabilityError() }}</small>@endif
            </div>
            <span class="tag push">{{ (int)$code->pending_count }} بانتظار الاعتماد</span>
            <a href="{{ route('discount-codes.edit',$code) }}">تعديل الكود</a>
            <a class="ws-button" href="{{ route('workshop.group',$code) }}">مراجعة الدفعة</a>
        </div>
    @empty<p>لا توجد أكواد مجموعات حاليًا.</p>@endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$codes])
</section>
@if($ladder->count())
<section class="stack">
    <h2>شرائح الخصم لكل طلب</h2>
    @foreach($ladder as $plan)
        <div class="ws-row entry"><b>{{ $plan->title }}</b> {{ $plan->rangeLabel() }} <b class="push">{{ $plan->discount_price }} د.أ</b></div>
    @endforeach
</section>
@endif
<section class="stack">
    <h2>أكواد الخصم الفردية</h2>
    @forelse($individual as $coupon)
        <div class="entry ws-row">
            @include('inventory_sashes.workshop.discount-badge', ['discount' => $details[$coupon->id]])
            <b>{{ $coupon->code_name }}</b>
            <span>{{ $coupon->discount_value }} {{ $coupon->discount_type === 'percentage' ? '%' : 'د.أ' }}</span>
            @if($coupon->availabilityError())<small>{{ $coupon->availabilityError() }}</small>@endif
            <a class="push" href="{{ route('workshop.orders',['discount_code_id'=>$coupon->id]) }}">طلبات الملابس ({{ $usage->get($coupon->id,0) }})</a>
            <a class="ws-button ghost" href="{{ route('discount-codes.edit',$coupon) }}">تعديل الكود</a>
        </div>
    @empty<p>لا توجد أكواد فردية حاليًا.</p>@endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$individual])
</section>
@endsection
