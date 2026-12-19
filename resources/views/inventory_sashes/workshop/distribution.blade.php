@php
    $scopes = [
        'tasks' => ['كل القطع المفتوحة', 'layers-outline'],
        'unassigned' => ['بانتظار التوزيع', 'account-clock-outline'],
        'assigned' => ['مع الموظفين', 'account-check-outline'],
    ];
    $stageQuery = ['view' => $scope, 'category' => $filter];
@endphp
<nav class="dist-scopes" aria-label="حالة توزيع القطع">
    @foreach($scopes as $id => [$title, $icon])
        <a href="{{ route('workshop.index', ['view' => $id]) }}#tasks" @if($scope === $id) aria-current="page" @endif>
            <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>
            <span>{{ $title }}</span>
            <strong>{{ number_format($counts[$id]) }}</strong>
        </a>
    @endforeach
</nav>

@if($shortages)
    <div class="dist-shortage">
        <i class="mdi mdi-alert-circle-outline" aria-hidden="true"></i>
        <span>بعد حساب المخزون والإنتاج الجاري، تحتاج طلبات الزبائن <strong>{{ number_format($shortages) }} {{ $shortages >= 3 && $shortages <= 10 ? 'قطع إضافية' : 'قطعة إضافية' }}</strong>.</span>
        <a href="{{ route('workshop.production') }}#needs">عرض النقص <i class="mdi mdi-arrow-left" aria-hidden="true"></i></a>
    </div>
@endif

@if($tasks->isNotEmpty())
    <div class="dist-tools">
        <nav aria-label="اختيار المرحلة">
            <a href="{{ route('workshop.index', $stageQuery) }}#tasks" @if(!$stageFilter) aria-current="page" @endif>
                كل المراحل <b>{{ $stageCounts->sum('quantity') }}</b>
            </a>
            @foreach($stageCounts as $id => $stage)
                <a href="{{ route('workshop.index', ['stage' => $id] + $stageQuery) }}#tasks" @if($stageFilter === $id) aria-current="page" @endif>
                    {{ $stage['name'] }} <b>{{ $stage['quantity'] }}</b>
                </a>
            @endforeach
        </nav>
        <form method="get" action="{{ route('workshop.index') }}#tasks">
            <input type="hidden" name="view" value="{{ $scope }}">
            <select class="dist-stage-picker" name="stage" aria-label="اختيار المرحلة" onchange="this.form.requestSubmit()">
                <option value="">كل المراحل ({{ $stageCounts->sum('quantity') }})</option>
                @foreach($stageCounts as $id => $stage)
                    <option value="{{ $id }}" @selected($stageFilter === $id)>{{ $stage['name'] }} ({{ $stage['quantity'] }})</option>
                @endforeach
            </select>
            @if($categories)
                <select name="category" aria-label="تصفية حسب المنتج واللون والمواصفات" onchange="this.form.requestSubmit()">
                    <option value="">كل المنتجات والألوان</option>
                    @foreach($categories as $id => $category)
                        <option value="{{ $id }}" @selected($filter === $id)>{{ $category['label'] }} ({{ $category['quantity'] }})</option>
                    @endforeach
                </select>
            @endif
            <noscript><button>عرض</button></noscript>
        </form>
    </div>
    @if($stageFilter || $filter)
        <div class="dist-filtered">
            <strong>المعروض {{ $groups->sum(fn ($items) => $items->count()) }} من {{ $counts[$scope] }} قطعة</strong>
            <a href="{{ route('workshop.index', ['view' => $scope]) }}#tasks">مسح الفلاتر</a>
        </div>
    @endif
    @if($groups->isEmpty())
        <p class="dist-empty">لا توجد قطع بهذه المواصفات في المرحلة المختارة.</p>
    @else
        <div class="dist-row dist-header" aria-hidden="true">
            <span>المنتج والمواصفات</span><span>المرحلة</span><span>الكمية</span>
            <span>بحاجة لتوزيع</span><span>مع الموظفين</span><span>الإجراء</span>
        </div>
    @endif
    @foreach($groups as $key => $items)
        @php
            $first = $items->first();
            $row = $allocation[$key];
            $team = $workers->get($first->stage_id, collect());
            $parts = explode(' · ', $first->label);
            $name = implode(' · ', array_slice($parts, 0, 2));
            $specs = implode(' · ', array_slice($parts, 2));
            $canSplit = $row['free'] && $team->isNotEmpty();
        @endphp
        <details class="dist-group" id="group-{{ $key }}" @if(request('group') === $key) open @endif>
            <summary class="dist-row">
                <span class="dist-product">
                    <strong>{{ $name }}</strong>
                    @if($canSplit)<i class="mdi mdi-chevron-down dist-more" aria-hidden="true"></i>@endif
                    @if($specs)<small>{{ $specs }}</small>@endif
                </span>
                <span class="dist-stage">{{ $first->name_ar }}</span>
                <span class="dist-amount"><span class="dist-label">الكمية</span> <b>{{ $items->count() }}</b></span>
                <span class="dist-free"><span class="dist-label">بحاجة لتوزيع</span>
                    @if($row['free'])<b>{{ $row['free'] }}</b>@else<i class="mdi mdi-check-circle-outline" aria-label="تم التوزيع"></i> 0 @endif
                </span>
                <span class="dist-people">
                    @forelse($row['workers'] as $worker)
                        <span>{{ $worker['name'] }} <b>{{ $worker['quantity'] }} <small>قطعة</small></b></span>
                    @empty
                        <small>لم يُعيّن موظف</small>
                    @endforelse
                </span>
                @if($canSplit)
                    <button type="button" class="dist-primary" hidden aria-haspopup="dialog" aria-controls="dist-split"
                            data-distribute="{{ $first->stage_id }}" data-variant="{{ $first->variant }}"
                            data-available="{{ $row['free'] }}" data-snapshot="{{ $row['snapshot'] }}"
                            data-personalized="{{ $row['personalized'] }}" data-product="{{ $first->label }}"
                            data-stage="{{ $first->name_ar }}">توزيع</button>
                @endif
                <span class="dist-action">
                    {{ $canSplit ? 'توزيع' : 'متابعة' }} <i class="mdi mdi-chevron-down" aria-hidden="true"></i>
                </span>
            </summary>
            <div class="dist-body">
                @if($team->isEmpty())
                    <div class="notice warn">
                        لا يوجد موظف متاح في هذه المرحلة.
                        @if($p['admin'])<a href="{{ route('workshop.staff') }}">إدارة الموظفين</a>@endif
                    </div>
                @elseif($row['personalized'] > 1)
                    <div class="panel stack dist-bulk">
                        <b>توزيع طلبات الزبائن من الأقدم للأحدث</b>
                        <form class="fields ws-assign" method="post" action="{{ route('workshop.assign-next') }}">@csrf
                            <input type="hidden" name="variant" value="{{ $first->variant }}">
                            <input type="hidden" name="stage_id" value="{{ $first->stage_id }}">
                            <label>الموظف<select required name="worker_id">
                                <option value="">اختر الموظف</option>
                                @foreach($team as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach
                            </select></label>
                            <label class="short">الكمية من {{ $row['personalized'] }}
                                <input name="quantity" required type="number" min="1" max="{{ min(10000, $row['personalized']) }}">
                            </label>
                            <button>تأكيد التوزيع</button>
                        </form>
                    </div>
                @endif
                @if($row['personalized'] > 1 && $team->isNotEmpty())
                    <details @if(request('group') === $key || $row['personalized'] < $row['free']) open @endif>
                        <summary>عرض التفاصيل وتوزيع كل قطعة على حدة</summary>
                        @include('inventory_sashes.workshop.task-piles')
                    </details>
                @else
                    @include('inventory_sashes.workshop.task-piles')
                @endif
            </div>
        </details>
    @endforeach
    @if($allocation->contains(fn ($row) => $row['free'] > 0))
        @include('inventory_sashes.workshop.distribution-modal')
    @endif
@else
    <div class="dist-empty">
        <i class="mdi mdi-check-circle-outline" aria-hidden="true"></i>
        @if($scope === 'unassigned')
            لا توجد قطع بانتظار التوزيع.
        @elseif($scope === 'assigned')
            لا توجد قطع مع الموظفين حاليًا.
        @else
            لا توجد مهام مفتوحة حاليًا.
        @endif
        @if($counts['tasks'])<a href="{{ route('workshop.index', ['view' => 'tasks']) }}#tasks">عرض كل القطع</a>@endif
    </div>
@endif
