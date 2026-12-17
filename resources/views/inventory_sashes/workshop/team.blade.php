@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الموظفون والعمولات')

@section('workshop_content')
@php($pay = \App\Services\InventorySashes\WorkshopPay::class)
<details id="create" class="panel" @if($errors->hasAny(['name', 'email', 'password'])) open @endif><summary>إضافة موظف جديد</summary>
    <form action="{{ route('workshop.staff.create') }}" method="post" class="fields">@csrf
        <label>الاسم<input required name="name" value="{{ old('name') }}"></label>
        <label>البريد<input type="email" name="email" required value="{{ old('email') }}"></label>
        <label>كلمة المرور<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
        <label>تأكيد كلمة المرور<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
        <button>إنشاء الحساب</button>
    </form>
</details>
@if($accounts->isNotEmpty())
    <details class="panel">
        <summary>ربط حساب موجود بالمشغل</summary>
        <form method="get" class="fields">
            <label>الحساب
                <select name="user" data-search-select="ابحث بالاسم أو البريد" required>
                    <option value="">اختر الحساب</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}">{{ $account->name }} · {{ $account->email }}</option>
                    @endforeach
                </select>
            </label>
            <button>تحديد القسم والأجر</button>
        </form>
    </details>
@endif
<section class="stack">
    <form class="fields" method="get">
        <label>الموظف<input type="search" name="search" value="{{ $search }}" placeholder="الاسم أو البريد الإلكتروني"></label>
        <label>القسم
            <select name="department">
                <option value="">كل الأقسام</option>
                @foreach($departments as $key=>$label)
                    <option value="{{ $key }}" @selected($filter === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button>عرض الموظفين</button>
        @if($filter || $search !== '')<a href="{{ route('workshop.staff') }}" class="ws-button ghost">إلغاء البحث</a>@endif
    </form>
    <h2>{{ $departments[$filter] ?? 'موظفو المشغل' }} · {{ $staff->count() }}</h2>
    @forelse($staff as $member)
        <div class="entry ws-row">
            <div>
                <h3>{{ $member->name }}</h3>
                <p>{{ implode('، ', $member->departments) ?: 'لم يُحدّد القسم بعد' }}</p>
            </div>
            @if(!$member->active)
                <span class="tag warn">غير مفعّل</span>
            @else
                <span class="tag">{{ $pay::TYPES[$member->pay_type] }}</span>
                @if($member->sales && $member->pay_type !== 'salary')
                    <span>{{ $pay::money($member->order_fils) }} د.أ لكل طلب</span>
                @endif
            @endif
            <div class="ws-row push ws-team-links">
                <a class="ws-button ghost" href="{{ route('workshop.statement', ['user'=>$member->id]) }}">كشف المستحقات</a>
                <a class="ws-button" href="{{ route('workshop.staff', ['user'=>$member->id]) }}">تعديل الأجر والصلاحيات</a>
            </div>
        </div>
    @empty
        <p>لا يوجد موظفون مطابقون.</p>
    @endforelse
</section>
@endsection
