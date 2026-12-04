@extends('admin.layout')
@section('content')
<div class="card p-4" dir="rtl">
    <h2>مجموعة {{ $discountCode->code_name ?: $discountCode->discount_code }}</h2>
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    <p>{{ $discountCode->plan?->title }} — {{ $orders->count() }} طلب فعّال</p>
    @if($discountCode->group_locked_at)
        <div class="alert alert-success">المجموعة مقفلة والأسعار مثبتة منذ {{ $discountCode->group_locked_at }}. لا تستقبل طلبات جديدة.</div>
    @else
        <div class="alert alert-warning">خصم الشريحة الحالية: {{ $discountCode->effectiveDiscount()['value'] }} د.أ لكل طلب، بحد أقصى سعر الطلب. السعر يتغير مع العدد حتى الاعتماد.</div>
    @endif
    <div class="table-responsive"><table class="table">
        <thead><tr><th>رقم الطلب</th><th>العميل</th><th>قبل الخصم</th><th>الخصم الفعلي</th><th>المطلوب</th></tr></thead>
        <tbody>@foreach($orders as $order)<tr>
            <td>#{{ $order->id }}</td><td>{{ $order->username_ar }}</td>
            <td>{{ number_format($order->final_price, 2) }}</td><td>{{ number_format($order->pricingSummary()['discount_amount'], 2) }}</td>
            <td>{{ number_format($order->final_price_with_discount, 2) }} د.أ</td>
        </tr>@endforeach</tbody>
        <tfoot><tr><th colspan="4">المجموع المطلوب</th><th>{{ number_format($orders->sum('final_price_with_discount'), 2) }} د.أ</th></tr></tfoot>
    </table></div>
    @unless($discountCode->group_locked_at)
        <p>الاعتماد يثبّت أسعار جميع الطلبات ويقفل تعديل العميل ويمنع انضمام طلبات جديدة. اعتمد المجموعة قبل تحصيل الدفع أو إنشاء بوليصة الشحن.</p>
        <form method="POST" action="{{ route('discount-codes.close-group', $discountCode) }}">
            @csrf<input type="hidden" name="revision" value="{{ $revision }}">
            <button class="btn btn-success" {{ $orders->isEmpty() ? 'disabled' : '' }}>اعتماد المجموعة وتثبيت الأسعار</button>
        </form>
    @endunless
    <h4 class="mt-4">آخر تغييرات الأسعار</h4>
    @foreach($events as $event)
        <details class="border-bottom py-2"><summary>{{ $event->created_at }} — {{ $event->action === 'locked' ? 'تثبيت الأسعار' : 'إعادة حساب' }} — {{ $event->order_count }} طلب — خصم {{ $event->discount }} د.أ</summary>
            @foreach(json_decode($event->changes, true) as $id => $change)<div>طلب #{{ $id }}: {{ $change['before'] }} ← {{ $change['after'] }} د.أ</div>@endforeach
        </details>
    @endforeach
</div>
@endsection
