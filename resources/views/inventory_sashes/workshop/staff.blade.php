@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الموظفون والعمولات')
@section('actions')
    <a class="ws-button ghost" href="{{ route('workshop.staff') }}">كل الموظفين</a>
    <a class="ws-button" href="{{ route('workshop.statement',['user'=>$person->id]) }}">كشف مستحقات {{ $person->name }}</a>
@endsection
@section('workshop_content')
@php($pay = \App\Services\InventorySashes\WorkshopPay::class)
<section class="stack">
    <form action="{{ route('workshop.staff.save',$person->id) }}" method="post" class="stack">@csrf @method('PUT')
        <div class="entry ws-row">
            <h2>{{ $person->name }}</h2><bdi>{{ $person->email }}</bdi>
            <label class="tag"><input type="checkbox" name="active" value="1" @checked($person->active)> حساب مشغل مفعّل</label>
        </div>
        <h3>المهام الإدارية والطلبات</h3>
        <div class="ws-row">
            @foreach($pay::ROLES as $key=>$name)<label><input type="checkbox" name="{{ $key }}" value="1" @checked($person->$key)> {{ $name }}</label>@endforeach
        </div>
        <h3>مراحل الإنتاج</h3>
        <div class="ws-row">
            @foreach($stages as $stage)<label><input type="checkbox" name="stages[]" value="{{ $stage->id }}" @checked($memberships->contains($stage->id))> {{ $stage->name_ar }}</label>@endforeach
        </div>
        <div class="fields entry" id="pay-settings">
            <label>نظام الأجر<select name="pay_type">@foreach($pay::TYPES as $key=>$name)<option value="{{ $key }}" @selected($person->pay_type===$key)>{{ $name }}</option>@endforeach</select></label>
            <label>راتب الشهر بالدينار<input type="number" name="salary" step="0.001" min="0" value="{{ $pay::money($salary) }}" required></label>
            <label>عمولة إدخال الطلب كاملًا<input type="number" step="0.001" min="0" name="order_rate" required value="{{ $pay::money($person->order_fils??0) }}"></label>
            <button>حفظ بيانات الموظف</button>
        </div>
        <p>يسري الراتب من الشهر الحالي. عند التعطيل يتوقف الدخول فورًا ويُوقف الراتب من الشهر القادم. أسعار العمولة الجديدة تنطبق على الطلبات والاعتمادات اللاحقة فقط. تبقى صلاحيات الإدارة والحسابات القديمة كما هي.</p>
    </form>
</section>
@if($person->active && $person->pay_type!=='salary')
<section class="stack">
    <h2>عمولة القطعة لكل مرحلة · {{ $person->name }}</h2>
    <p>السعر الخاص بالمواصفة يسبق السعر العام. استخدم مجموعة واحدة مثل نوع الوشاح لكل منتج ومرحلة. يلزم سعر صريح حتى لو كان صفرًا.</p>
    @foreach($products as $product)
        @php($available = $steps->get($product->id,collect())->whereIn('stage_id',$memberships))
        @php($prices = $rates->where('product_id',$product->id))
        @continue(!$available->count() && !$prices->count())
        <details class="nest" @if($prices->count()) open @endif><summary>{{ $product->name }} · {{ $prices->count() }} أسعار</summary>
            @if($available->count())
                <form method="post" action="{{ route('workshop.rate',$person->id) }}" class="fields">@csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                    <label>المرحلة<select name="stage_id">@foreach($available as $step)<option value="{{ $step->stage_id }}">{{ $stages->firstWhere('id',$step->stage_id)->name_ar }}</option>@endforeach</select></label>
                    <label>المواصفة<select name="option_id"><option value="0">سعر عام</option>
                        @foreach($product->optionGroups->where('display','choice') as $group)
                            @foreach($group->values as $value)<option value="{{ $value->id }}">{{ $group->name }} · {{ $value->name }}</option>@endforeach
                        @endforeach
                    </select></label>
                    <label>سعر القطعة بالدينار<input name="price" type="number" step="0.001" min="0" required></label>
                    <button>حفظ السعر</button>
                </form>
            @endif
            @foreach($prices as $rate)
                <div class="ws-row entry">
                    {{ $stages->firstWhere('id',$rate->stage_id)->name_ar }} ·
                    {{ $rate->option_id ? ($product->optionGroups->flatMap->values->firstWhere('id',$rate->option_id)->name ?? 'خيار محذوف') : 'عام' }}
                    <b>{{ $pay::money($rate->rate_fils) }} د.أ</b>
                    <form class="push" method="post" data-confirm="إزالة هذا السعر من عمولات {{ $person->name }}؟" action="{{ route('workshop.rate.remove',[$person->id,$rate->id]) }}">@csrf @method('DELETE')<button class="danger">إزالة السعر</button></form>
                </div>
            @endforeach
        </details>
    @endforeach
</section>
@endif
@endsection
