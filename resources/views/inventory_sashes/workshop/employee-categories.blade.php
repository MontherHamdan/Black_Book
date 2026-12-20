@php
    $choices = collect($categories)->groupBy(fn ($entry, $key) => Str::before($key, '-'), preserveKeys: true);
@endphp
<form class="job-filters" method="get" action="{{ route('workshop.index') }}">
    <label>المنتج
        <select name="product">
            <option value="">كل المنتجات</option>
            @foreach($choices->get('product', []) as $id => $choice)
                <option value="{{ $id }}" @selected(($filters['product'] ?? '') === $id)>{{ $choice['label'] }} × {{ $choice['quantity'] }}</option>
            @endforeach
        </select>
    </label>
    <label>النوع
        <select name="category">
            <option value="">كل الأنواع</option>
            @foreach(['option' => 'المواصفات', 'color' => 'اللون', 'stage' => 'المرحلة'] as $key => $label)
                @continue(!$choices->has($key) || ($key === 'stage' && $choices[$key]->count() === 1))
                <optgroup label="{{ $label }}">
                    @foreach($choices[$key] as $id => $choice)
                        <option value="{{ $id }}" @selected(($filters['category'] ?? '') === $id)>{{ $choice['label'] }} × {{ $choice['quantity'] }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
    </label>
    <noscript><button type="submit">عرض الفئات</button></noscript>
</form>
<div class="job-list-heading">
    <h2>اختر الفئة</h2>
    @if($filters)<a href="{{ route('workshop.index') }}">مسح الفلاتر</a>@endif
</div>
<div class="job-categories">
    @foreach($groups as $key => $items)
        @php($summary = $summaries[$key])
        <a class="job-category" href="{{ route('workshop.index', ['group' => $key] + $filters) }}">
            <span>
                <strong>{{ $summary['name'] }}</strong>
                @if($stages->count() > 1)<span class="job-stage">{{ preg_replace('/\s*\(تجريبي\)$/u', '', $items->first()->name_ar) }}</span>@endif
                @if($summary['details'])<span class="job-description">{{ $summary['details'] }}</span>@endif
            </span>
            <b>{{ $items->count() }} {{ $items->count() >= 3 && $items->count() <= 10 ? 'قطع' : 'قطعة' }}</b>
            <i class="mdi mdi-chevron-left" aria-hidden="true"></i>
        </a>
    @endforeach
</div>
