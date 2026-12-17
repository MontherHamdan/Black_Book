@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الإنتاج والاحتياج')
@section('actions')
    <a class="ws-button" href="#new">أمر إنتاج جديد</a>
    @if($p['admin'])<a href="{{ route('inventory-sashes.products.index') }}">تعريف المنتجات واستهلاك المواد</a>@endif
@endsection
@section('workshop_content')
<section class="stack">
    <h2>تغطية الطلبات المفتوحة</h2>
    <p>الجاهز يشمل القطع المحجوزة للتخصيص والتجميع. يُحسب النقص بعد احتساب القطع الموجودة قيد الإنتاج.</p>
    @forelse($needs as $row)
        <div class="entry stack">
            <b>{{ $row['line']->label }}</b>
            <div class="ws-row">
                <span>مطلوب {{ $row['demand'] }}</span><span class="tag">جاهز أو محجوز {{ $row['ready'] }}</span>
                @foreach($row['working'] as $name=>$count)<span class="tag warn">{{ $name }} × {{ $count }}</span>@endforeach
                @if($row['missing'])
                    @php($first = $steps->get($row['line']->product_id,collect())->first(fn($step)=>!isset($conditions[$row['line']->product_id][$step->stage_id]) || in_array($conditions[$row['line']->product_id][$step->stage_id],json_decode($row['line']->options,true))))
                    <a href="{{ route('workshop.production',['line'=>$row['line']->id]) }}#new" class="ws-button push">فتح أمر {{ $first ? $stages[$first->stage_id]->name_ar : 'إنتاج' }} لـ {{ $row['missing'] }} قطعة ناقصة</a>
                @else<span class="muted push">لا حاجة لأمر إضافي</span>@endif
            </div>
        </div>
    @empty<p>لا توجد طلبات مفتوحة.</p>@endforelse
</section>
<section id="new" class="stack">
    <h2>أمر إنتاج للمخزون</h2>
    <p>تظهر الكمية المتوقعة لكل مرحلة. يُخصم الاستهلاك الفعلي عند اعتماد كل دفعة منجزة.</p>
    <form method="post" action="{{ route('workshop.batch') }}" class="stack">
        @csrf
        <input type="hidden" name="submission" value="{{ old('submission',Str::uuid()) }}">
        @include('inventory_sashes.workshop.products',['sale'=>false])
        <button>فتح أمر وتوزيع العمل</button>
    </form>
</section>
<section class="stack">
    <h2>أوامر الإنتاج</h2>
    @forelse($batches as $batch)
        <div class="entry ws-row"><b>#{{ $batch->id }}</b> {{ $batch->label }} <span class="tag">{{ $batch->quantity }} قطعة</span>
            <small class="push">{{ $batch->created_at }}</small>
        </div>
    @empty<p>لا توجد أوامر بعد.</p>@endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$batches])
</section>
@if($p['admin'])
    <details class="panel stack"><summary>توقيت المراحل وشروط التنفيذ</summary>
        <p>رتّب مراحل المخزون قبل مراحل التخصيص. توقيت كل مرحلة مشترك بين المنتجات. تحتفظ الأوامر الموجودة بمسارها عند الإنشاء.</p>
        @foreach($stages as $stage)
            <form method="post" action="{{ route('workshop.stage',$stage->id) }}" class="entry fields">@csrf
                <b>{{ $stage->name_ar }}</b>
                <select name="per_order" aria-label="التوقيت">
                    <option value="0">إنتاج للمخزون</option><option value="1" @selected($stage->per_order)>بعد حجز القطعة لطلب الزبون</option>
                </select>
                <button class="ghost">حفظ التوقيت</button>
            </form>
        @endforeach
        <h3>تنفيذ مرحلة لمواصفة محددة فقط</h3>
        @foreach($products as $product)
            @continue(!$product->optionGroups->contains('display','choice'))
            <details class="nest"><summary>{{ $product->name }}</summary>
                @foreach($steps->get($product->id,[]) as $step)
                    <form method="post" action="{{ route('workshop.condition') }}" class="entry fields">@csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <input type="hidden" name="stage_id" value="{{ $step->stage_id }}">
                        <b>{{ $stages[$step->stage_id]->name_ar }}</b>
                        <select name="option_id" aria-label="شرط المرحلة"><option value="">جميع المواصفات</option>
                            @foreach($product->optionGroups->where('display','choice') as $group)
                                @foreach($group->values as $value)
                                    <option value="{{ $value->id }}" @selected(($conditions[$product->id][$step->stage_id]??null)===$value->id)>{{ $group->name }} · {{ $value->name }}</option>
                                @endforeach
                            @endforeach
                        </select>
                        <button class="ghost">حفظ الشرط</button>
                    </form>
                @endforeach
            </details>
        @endforeach
    </details>
@endif
@endsection
