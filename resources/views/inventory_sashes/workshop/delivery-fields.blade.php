@php
    $place = old('delivery_target', $delivery['delivery_target'] ?? 'home');
    $places = ['home' => ['عنوان الزبون', 'home-outline'], 'university' => ['جامعة', 'school-outline'], 'college' => ['كلية', 'domain']];
    if (!is_string($place) || !isset($places[$place])) $place = 'home';
@endphp
<fieldset id="delivery-target">
    <legend>مكان التوصيل</legend>
    <div class="ws-places">
        @foreach($places as $type => [$name, $icon])
            <label>
                <input type="radio" name="delivery_target" value="{{ $type }}" @checked($place === $type)>
                <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>
                {{ $name }}
            </label>
        @endforeach
    </div>
</fieldset>
<div class="fields" data-place="home" @if($place !== 'home') hidden @endif>
    <label>المحافظة<select name="governorate_id" data-old="{{ old('governorate_id', $delivery['governorate_id'] ?? '') }}" required></select></label>
    <label>المدينة<select name="city_id" data-old="{{ old('city_id', $delivery['city_id'] ?? '') }}" required></select></label>
    <label>الحي<select name="area_id" data-old="{{ old('area_id', $delivery['area_id'] ?? '') }}" required></select></label>
    <label>تفاصيل العنوان<input name="address" maxlength="250" value="{{ old('address', $delivery['address'] ?? '') }}" placeholder="الشارع ورقم المبنى"></label>
</div>
@foreach($campuses as $type => $items)
    @php($name = $type === 'college' ? 'الكلية' : 'الجامعة')
    <div class="ws-campus" data-place="{{ $type }}" @if($place !== $type) hidden @endif>
        <label for="campus-{{ $type }}">اسم {{ $name }}</label>
        <select id="campus-{{ $type }}" name="institution_id" required @disabled($place !== $type)
                data-search-select="ابحث باسم {{ $name }}" aria-describedby="campus-address">
            <option value="">اختر {{ $name }}</option>
            @foreach($items as $item)
                <option value="{{ $item->id }}" @selected($place === $type && (string) old('institution_id', $delivery['institution_id'] ?? '') === (string) $item->id)
                        data-address="{{ implode('، ', array_unique(array_filter([$item->governorate, $item->town, $item->area]))) }}">{{ $item->name }}</option>
            @endforeach
        </select>
        @if($items->isEmpty())<p class="notice warn">لا توجد أسماء مسجّلة في هذه القائمة.</p>@endif
    </div>
@endforeach
<p id="campus-address" role="status" hidden></p>
<div class="notice" id="group-address" hidden>
    <input type="hidden" name="delivery_target" value="group" disabled>
    <strong>عنوان توصيل المجموعة</strong>
    <div></div>
</div>
