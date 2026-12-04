@extends('admin.layout')
@section('content')
<div class="card p-4" dir="rtl">
    <h2>مجموعة {{ $discountCode->code_name ?: $discountCode->discount_code }}</h2>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <p>{{ $discountCode->plan?->title }} — {{ $orders->count() }} طلب فعّال</p>
    @php($pendingCount = $orders->whereNull('group_pricing_batch_id')->count())
    <div class="alert alert-info">خصم الشريحة الحالية: {{ $discountCode->effectiveDiscount($orders->count())['value'] }} د.أ لكل طلب قبل تثبيت سعره. الكود يستقبل طلبات جديدة.</div>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>رقم الطلب</th><th>العميل</th><th>قبل الخصم</th><th>الخصم الفعلي</th><th>المطلوب</th><th>حالة السعر</th></tr></thead>
        <tbody>@foreach($orders as $order)<tr>
            <td>#{{ $order->id }}</td><td>{{ $order->username_ar }}</td>
            <td>{{ number_format($order->final_price, 2) }}</td><td>{{ number_format($order->pricingSummary()['discount_amount'], 2) }}</td>
            <td>{{ number_format($order->final_price_with_discount, 2) }} د.أ</td>
            <td>{{ $order->group_pricing_batch_id === null ? 'مبدئي' : 'مثبت' }}</td>
        </tr>@endforeach</tbody>
        <tfoot><tr><th colspan="4">المجموع المطلوب</th><th>{{ number_format($orders->sum('final_price_with_discount'), 2) }} د.أ</th><th></th></tr></tfoot>
    </table></div>
    @if($pendingCount > 0)
        <p>يوجد {{ $pendingCount }} طلب بانتظار تثبيت السعر. اعتمد الدفعة قبل تحصيل الدفع أو إنشاء بوليصة الشحن.</p>
        <form method="POST" action="{{ route('discount-codes.close-group', $discountCode) }}">
            @csrf<input type="hidden" name="revision" value="{{ $revision }}">
            <button class="btn btn-success">اعتماد الدفعة وتثبيت الأسعار</button>
        </form>
    @endif
    <h4 class="mt-4">آخر تغييرات الأسعار</h4>
    @foreach($events as $event)
        <details class="border-bottom py-2"><summary>{{ $event->created_at }} — {{ match($event->action) { 'locked' => 'تثبيت الأسعار', 'preserved' => 'حفظ أسعار الشحنة السابقة', default => 'إعادة حساب' } }} — {{ $event->order_count }} طلب @if($event->action !== 'preserved') — خصم {{ $event->discount }} د.أ @endif</summary>
            @foreach(json_decode($event->changes, true) as $id => $change)<div>طلب #{{ $id }}: {{ $change['before'] }} ← {{ $change['after'] }} د.أ</div>@endforeach
        </details>
    @endforeach
</div>
@endsection
