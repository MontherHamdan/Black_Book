@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', 'الستاندات والرفوف')
@section('actions')
    @if($p['supervise'])<a class="ws-button ghost" href="{{ route('workshop.inventory') }}">مخزون المنتجات</a>@endif
@endsection
@section('workshop_content')
<section>
    <form method="get" action="{{ route('workshop.locations') }}" class="fields ws-location-search" role="search" aria-label="البحث عن قطع الطلب">
        <label>ابحث برقم الهاتف أو اسم الزبون أو رقم الطلب أو كود الخصم
            <input type="search" name="search" value="{{ $search ?? '' }}" maxlength="255" placeholder="اكتب هنا للبحث عن قطع الطلب">
        </label>
        <button type="submit"><i class="mdi mdi-magnify" aria-hidden="true"></i> بحث</button>
        @isset($matches)
            <a class="ws-button ghost" href="{{ route('workshop.locations') }}">مسح البحث</a>
        @endisset
    </form>
</section>
@isset($matches)
    @include('inventory_sashes.workshop.location-results')
@else
<section class="stack">
    <h2>إضافة موقع تخزين</h2>
    <p>اترك اسم الرف فارغًا لتسجيل ستاند كامل. تخصيص الموقع للطلب يستمر حتى خروجه للتوصيل.</p>
    <form method="post" action="{{ route('workshop.location') }}" class="fields">@csrf
        <label>الستاند<input required maxlength="80" name="stand" value="{{ old('stand') }}"></label>
        <label>الرف أو الحرف<input maxlength="80" name="shelf" value="{{ old('shelf') }}"></label>
        <label>النوع<select name="kind"><option value="plain">سادة</option><option value="embroidered">مطرّز</option></select></label>
        <label>التخصيص<select name="order_id"><option value="">عام</option>
            @foreach($orders as $id)<option value="{{ $id }}">طلب #{{ $id }}</option>@endforeach
        </select></label>
        <button>حفظ الموقع</button>
    </form>
</section>
@foreach($places->groupBy('stand') as $name=>$shelves)
    <section class="stack">
        <h2>{{ $name }}</h2>
        @foreach($shelves as $place)
            @php($items = $stock->get($place->id,collect()))
            <details class="entry" @if($items->count()) open @endif>
                <summary>{{ $place->shelf ?: 'الستاند كامل' }} · {{ $place->kind==='plain'?'سادة':'مطرّز' }}
                    @if($place->order_id) · محجوز للطلب #{{ $place->order_id }} @endif
                    <span class="tag">{{ $items->sum('qty') }} قطعة</span>
                </summary>
                @forelse($items as $item)
                    <div class="ws-row">{{ $item->label }} × {{ $item->qty }}
                        @if($item->order_id)<a href="{{ route('workshop.order',$item->order_id) }}">طلب #{{ $item->order_id }}</a>@endif
                        <small>{{ $item->stock_pick ? 'جاهزة لتجهيز الكيس' : ($item->name_ar ?: ($item->order_id ? 'بانتظار التجميع' : ($item->sewing_run_id ? 'مخيط بالمخزون' : 'متاح للحجز'))) }}</small>
                    </div>
                @empty
                <form class="fields" method="post" action="{{ route('workshop.reserve',$place->id) }}">@csrf @method('PUT')
                    <label>الموقع فارغ<select name="order_id"><option value="">عام</option>
                        @foreach($orders as $id)<option value="{{ $id }}" @selected($id===$place->order_id)>طلب #{{ $id }}</option>@endforeach
                    </select></label>
                    <button class="ghost">تحديث الحجز</button>
                </form>
                @endforelse
            </details>
        @endforeach
    </section>
@endforeach
@endisset
@endsection
