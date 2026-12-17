@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@section('title', $p['admin'] ? 'إدارة المشغل' : 'المهام والمتابعة')
@section('actions')
    @if($manager)<a class="ws-button" href="{{ route('workshop.production') }}#new">أمر إنتاج جديد</a>@endif
    @if($p['sales'])<a class="ws-button ghost" href="{{ route('workshop.orders') }}#create">طلب زبون جديد</a>@endif
    @if(!$p['admin'] && ($p['collect'] || $p['dispatch']))<a href="{{ route('workshop.orders') }}">فتح قائمة التجميع والتوصيل</a>@endif
@endsection
@section('workshop_content')
@if($p['admin'])
    <nav class="ws-tabs" aria-label="أقسام المشغل">
        @foreach(['tasks'=>'كل المهام','unassigned'=>'غير موزّع','approvals'=>'بانتظار الاعتماد','reports'=>'سجل الإنجازات','help'=>'بانتظار الرد','answered'=>'الردود السابقة'] as $key=>$label)
            <a href="{{ route('workshop.index',['view'=>$key]) }}" @if($view===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@else
<div class="grid">
    <section><p>{{ $manager ? 'قطع بانتظار العمل أو التوزيع' : 'القطع المطلوبة منك' }}</p><div class="metric">{{ $tasks->count() }}</div></section>
    <section><p>سجل الإنجازات</p><a class="metric" href="#reports">{{ $reports->total() }}</a></section>
    <section><p>طلبات المساعدة</p>
        @if($tickets->total())<a class="metric" href="#help">{{ $tickets->total() }}</a>
        @else<div class="metric">0</div>@endif
    </section>
</div>
@endif
@if(!empty($shortages))
    <div class="notice warn">تحتاج الطلبات المفتوحة إلى إنتاج {{ $shortages }} قطعة إضافية. <a href="{{ route('workshop.production') }}">استعراض النقص حسب المنتج والمرحلة</a></div>
@endif
@if(isset($tickets) && ($p['admin'] || $tickets->count()))
<section id="help" class="stack">
    <h2>{{ $p['follow'] ? 'متابعة طلبات المساعدة' : 'أسئلتي وردود المتابعة' }}</h2>
    @forelse($tickets as $ticket)
        <div class="entry stack">
            <div class="ws-row"><b>{{ $ticket->name }} · {{ $ticket->name_ar }}</b> أمر #{{ $ticket->batch_id }} · {{ $ticket->label }}
                @if($ticket->order_id && $p['follow'])<a href="{{ route('workshop.order',$ticket->order_id) }}">الطلب #{{ $ticket->order_id }}</a>@endif
                <span @class(['tag','warn'=>!$ticket->answered_at])>{{ $ticket->answered_at ? 'تم الرد' : 'بانتظار المتابعة' }}</span>
            </div>
            <p>القطع {{ implode('، ',json_decode($ticket->unit_ids,true)) }}</p>
            @if($ticket->details && $p['follow'])<div class="copy">{{ $ticket->details }}</div>@endif
            <div class="copy">{{ $ticket->question }}</div>
            @if($ticket->answered_at)<div class="notice copy">{{ $ticket->answer }}</div>
            @elseif($p['follow'])
                <form method="post" action="{{ route('workshop.answer',$ticket->id) }}" class="fields">@csrf
                    <label>رد المتابعة<input required name="answer" maxlength="2000"></label>
                    @if($ticket->line_id)<label>تصحيح يضاف لتعليمات هذا البند (اختياري)<input name="correction" maxlength="2000"></label>@endif
                    <button>رد وإعادة للعمل</button>
                </form>
            @endif
        </div>
    @empty
        <p>{{ $view === 'answered' ? 'لا توجد ردود سابقة.' : 'لا توجد طلبات مساعدة بانتظار الرد.' }}</p>
    @endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$tickets])
</section>
@endif
@isset($tasks)
<section class="stack" id="tasks">
    <h2>{{ $manager ? 'توزيع العمل حسب المرحلة والمنتج' : 'مهامي حسب المرحلة والمنتج' }} · {{ $tasks->count() }} قطعة</h2>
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
            <details @if(!$manager || $byProduct->has(request('category'))) open @endif>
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
        @php($available = $items->whereNotNull('line_id')->whereNull('worker_id')->count())
        <details class="nest" id="group-{{ $key }}" @if(request('group')===$key || request()->filled('category') || ($view === 'unassigned' && $groups->count() === 1)) open @endif>
            <summary><span class="tag">{{ $items->count() }} قطعة</span> {{ $first->name_ar }} · {{ $first->label }}</summary>
            @if($manager && $available>1)
                <div class="panel stack">
                    <b>توزيع قطع الطلبات حسب الأقدم · {{ $available }} غير موزّعة</b>
                    <form class="fields" method="post" action="{{ route('workshop.assign-next') }}">@csrf
                        <input type="hidden" name="variant" value="{{ $first->variant }}">
                        <input type="hidden" name="stage_id" value="{{ $first->stage_id }}">
                        <label>الموظف<select required name="worker_id"><option value="">اختر الموظف</option>
                            @foreach($workers->get($first->stage_id,[]) as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach
                        </select></label>
                        <label class="short">الكمية<input name="quantity" required type="number" min="1" max="{{ min(10000,$available) }}"></label>
                        <button>توزيع الدفعة</button>
                    </form>
                </div>
            @endif
            @foreach($pages[$key] as $pile)
                @php($unit = $pile->first())
                @php($line = $lines->get($unit->line_id))
                @php($place = $places->get($unit->location_id))
                <div class="panel stack">
                    <div class="ws-row">
                        <b>أمر #{{ $unit->batch_id }}</b> · {{ $pile->count() }} قطعة
                        @if($manager)<span class="tag">{{ $unit->name ?: 'غير موزّع' }}</span>@endif
                        @if($line) طلب #{{ $line->order_id }} · قطعة #{{ $unit->id }} @endif
                        @if($place)<span class="push">من {{ $place->stand }} {{ $place->shelf }}</span>@endif
                    </div>
                    @if($line?->details)<div class="copy">{{ $line->details }}</div>@endif
                    @if($line?->attachment)<a target="_blank" rel="noopener" href="{{ route('workshop.file',$unit->line_id) }}">عرض الصورة المرفقة</a>@endif
                    @foreach(json_decode($line?->images ?? '[]') as $index => $image)
                        <a href="{{ route('workshop.file',[$line->id,'image'=>$index]) }}" target="_blank" rel="noopener">عرض صورة · {{ $image->label }}</a>
                    @endforeach
                    @if($manager)
                        <form method="post" class="fields" action="{{ route('workshop.assign') }}">@csrf
                            @include('inventory_sashes.workshop.task')
                            <label>الموظف<select name="worker_id" @required(!$unit->worker_id)><option value="">{{ $unit->worker_id ? 'إلغاء التعيين' : 'اختر الموظف' }}</option>
                            @foreach($workers->get($unit->stage_id,[]) as $worker)<option value="{{ $worker->id }}" @selected($unit->worker_id === $worker->id)>{{ $worker->name }}</option>@endforeach
                            </select></label>
                            <button class="ghost">{{ $unit->worker_id ? 'تحديث التوزيع' : 'تسليم للموظف' }}</button>
                        </form>
                    @endif
                    @if($manager)<details><summary>تسجيل الإنجاز بالنيابة عن الموظف</summary>@endif
                    <form action="{{ route('workshop.report') }}" method="post" class="fields">@csrf
                        <input type="hidden" name="submission" value="{{ Str::uuid() }}">
                        @include('inventory_sashes.workshop.task')
                        @if($manager && !$unit->worker_id)
                            <label>أنجز العمل<select required name="worker_id"><option value="">اختر الموظف</option>
                            @foreach($workers->get($unit->stage_id,[]) as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach
                            </select></label>
                        @endif
                        @include('inventory_sashes.workshop.destination',['orderId'=>$line?->order_id])
                        <button>تسجيل الإنجاز</button>
                    </form>
                    @if($manager)</details>@endif
                    @if($unit->worker_id === auth()->id())
                        <details><summary>طلب مساعدة</summary>
                            <form method="post" action="{{ route('workshop.help') }}" class="fields">@csrf
                                @include('inventory_sashes.workshop.task')
                                <label>شو بدّه توضيح؟<input name="question" required maxlength="2000"></label>
                                <button class="ghost">إرسال للمتابعة</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach
            @include('inventory_sashes.workshop.pages',['pages'=>$pages[$key]])
        </details>
    @empty
        <p>{{ $view === 'unassigned' ? 'لا توجد قطع بانتظار التوزيع.' : 'لا توجد مهام مفتوحة حاليًا.' }}</p>
    @endforelse
    @if($stages->count())
        <details class="entry"><summary>سجّل إنجازًا من كمية غير موزّعة للمخزون</summary>
            <form action="{{ route('workshop.report') }}" method="post" class="fields">@csrf
                <input type="hidden" name="submission" value="{{ Str::uuid() }}">
                <label class="short">رقم الأمر<input required type="number" min="1" name="batch_id"></label>
                <label>المرحلة<select name="stage_id">@foreach($stages as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
                <label class="short">الكمية<input name="quantity" type="number" min="1" required></label>
                @include('inventory_sashes.workshop.destination',['orderId'=>null])
                <button>تسجيل الإنجاز</button>
            </form>
        </details>
    @endif
</section>
@endisset
@isset($reports)
<section class="stack" id="reports">
    <h2>{{ $view === 'approvals' ? 'إنجازات بانتظار الاعتماد' : 'سجل الإنجازات' }} · {{ $reports->total() }}</h2>
    @forelse($reports as $report)
        <div class="ws-row entry">
            <div><b>{{ $report->name }} · {{ $report->name_ar }} × {{ $report->quantity }}</b>
                <p>أمر #{{ $report->batch_id }} · {{ $report->label }} · {{ $report->stand }} {{ $report->shelf }}</p>
                <small>سجّله {{ $report->reporter }} · {{ $report->created_at }}
                    @if($report->reviewed_at) · راجعه {{ $report->reviewer }} · {{ $report->reviewed_at }} @endif
                </small>
                @if($manager && $report->materials && json_decode($report->materials,true))
                    <details><summary>المواد المخصومة</summary>
                        @foreach(json_decode($report->materials,true) as $material)
                            <p>{{ $material['name'] }} · {{ $material['amount'] }} {{ $material['unit'] }} · الرصيد بعد الخصم {{ $material['after'] }}</p>
                        @endforeach
                    </details>
                @endif
            </div>
            <span @class(['tag push','warn'=>$report->status==='pending','danger'=>$report->status==='rejected'])>{{ ['pending'=>'بانتظار الاعتماد','approved'=>'معتمد','rejected'=>'أعيد للموظف'][$report->status] }}</span>
            @if($p['admin'] && $report->status==='pending')
                <div class="ws-decisions">
                    <form method="post" data-confirm="اعتماد {{ $report->quantity }} قطعة للموظف {{ $report->name }} في مرحلة {{ $report->name_ar }} وترحيلها؟" action="{{ route('workshop.review',[$report->id,'approve']) }}">@csrf<button>اعتماد</button></form>
                    <form method="post" data-confirm="إعادة {{ $report->quantity }} قطعة إلى {{ $report->name }} دون اعتمادها؟" action="{{ route('workshop.review',[$report->id,'reject']) }}">@csrf<button class="danger">إعادة للموظف</button></form>
                </div>
            @endif
        </div>
    @empty
        <p>{{ $view === 'approvals' ? 'لا توجد إنجازات بانتظار الاعتماد.' : 'لا توجد إنجازات مسجلة بعد.' }}</p>
    @endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$reports])
</section>
@endisset
@endsection
