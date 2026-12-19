<h2>مهامي حسب المرحلة والمنتج · {{ $tasks->count() }} قطعة</h2>
@if($categories)
    @php($byStage = collect($categories)->filter(fn ($item, $key) => str_starts_with($key, 'stage-')))
    @php($byProduct = collect($categories)->diffKeys($byStage))
    <div class="ws-row">
        <a class="tag ghost" href="{{ route('workshop.index', request()->only('view')) }}#tasks">الكل</a>
        @foreach($byStage as $id=>$category)
            <a @class(['tag', 'ghost'=>request('category')!==$id, 'warn'=>request('category')===$id]) href="{{ route('workshop.index',['category'=>$id] + request()->only('view')) }}#tasks">{{ $category['label'] }} × {{ $category['quantity'] }}</a>
        @endforeach
    </div>
    @if($byProduct->isNotEmpty())
        <details open>
            <summary>حسب اللون ونوع المنتج</summary>
            <div class="ws-row">
                @foreach($byProduct as $id=>$category)
                    <a @class(['tag','warn'=>request('category')===$id]) href="{{ route('workshop.index',['category'=>$id] + request()->only('view')) }}#tasks">{{ $category['label'] }} × {{ $category['quantity'] }}</a>
                @endforeach
            </div>
        </details>
    @endif
@endif
@forelse($groups as $key=>$items)
    @php($first = $items->first())
    <details class="nest" id="group-{{ $key }}" @if(request('group')===$key || request()->filled('category')) open @endif>
        <summary><span class="tag">{{ $items->count() }} قطعة</span> {{ $first->name_ar }} · {{ $first->label }}</summary>
        @include('inventory_sashes.workshop.task-piles')
    </details>
@empty
    <p>لا توجد مهام مفتوحة حاليًا.</p>
@endforelse
