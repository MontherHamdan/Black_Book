@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'كشف المستحقات')
@section('workshop_content')
@php($pay = \App\Services\InventorySashes\WorkshopPay::class)
<section>
    <form class="fields" method="get">
        @if($p['admin'])
            <label>الموظف<select name="user" data-search-select="ابحث باسم الموظف" required><option value="">اختر الموظف</option>@foreach($users as $employee)<option value="{{ $employee->id }}" @selected(request()->filled('user') && $employee->id===$user->id)>{{ $employee->name }}</option>@endforeach</select></label>
        @else<b>{{ $user->name }}</b>@endif
        <label>الشهر<input type="month" name="month" value="{{ $month }}" required></label>
        <button>عرض الكشف</button>
    </form>
</section>
@if(!$p['admin'] || request()->filled('user'))
<h2 class="mb-3">{{ $user->name }} · <bdi>{{ $month }}</bdi></h2>
<div class="grid">
    @foreach(['الراتب'=>$salary,'إدخال الطلبات'=>$sales->sum('commission_fils'),'عمولات الإنتاج'=>$work->sum('commission_fils'),'المجموع بالدينار'=>$total] as $label=>$value)
        <section><p>{{ $label }}</p><div class="metric">{{ $pay::money($value) }}</div></section>
    @endforeach
</div>
<section class="stack">
    <h2>الأعمال المعتمدة · {{ $work->sum('quantity') }} قطعة عبر المراحل</h2>
    <div class="scroll"><table>
        <thead><tr><th>الاعتماد</th><th>الأمر والمنتج</th><th>المرحلة</th><th>العدد</th><th>سعر القطعة</th><th>العمولة</th></tr></thead>
        @foreach($work as $row)
            <tr><td>{{ $row->reviewed_at }}</td><td>#{{ $row->batch_id }} · {{ $row->label }}</td><td>{{ $row->name_ar }}</td><td>{{ $row->quantity }}</td><td>{{ $pay::money($row->rate_fils) }}</td><td>{{ $pay::money($row->commission_fils) }}</td></tr>
        @endforeach
    </table></div>
</section>
<section class="stack">
    <h2>الطلبات المدخلة · {{ $sales->count() }}</h2>
    @foreach($sales as $sale)
        <div class="entry ws-row">طلب #{{ $sale->id }} · {{ $sale->created_at }}<strong class="push">{{ $pay::money($sale->commission_fils) }} د.أ</strong></div>
    @endforeach
</section>
@endif
@endsection
