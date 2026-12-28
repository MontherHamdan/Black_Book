@extends('inventory_sashes.workshop.layout')
@php($p = request()->attributes->get('workshop'))
@php($employeeDesk = $view === 'employee' && !$manager && $stages->isNotEmpty())
@section('title', match ($view) {
    'tasks', 'assigned', 'unassigned' => 'توزيع العمل',
    'approvals', 'reports' => 'اعتماد الإنجازات',
    'help', 'answered' => 'طلبات المساعدة',
    default => $employeeDesk && $stages->count() === 1 ? 'مهام '.preg_replace('/\s*\(تجريبي\)$/u', '', $stages->first()) : 'المهام والمتابعة',
})
@if($employeeDesk)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('assets/css/workshop-employee.css') }}?v={{ filemtime(public_path('assets/css/workshop-employee.css')) }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('assets/js/workshop-employee.js') }}?v={{ filemtime(public_path('assets/js/workshop-employee.js')) }}"></script>
    @endpush
@elseif(isset($tasks) && $manager)
    @push('styles')
        <link rel="stylesheet" href="{{ asset('assets/css/workshop-tasks.css') }}?v={{ filemtime(public_path('assets/css/workshop-tasks.css')) }}">
    @endpush
@endif
@section('actions')
    @if($manager)<a class="ws-button" href="{{ route(config('workshop.self_service', true) ? 'workshop.season' : 'workshop.production.new') }}">أمر إنتاج جديد</a>@endif
    @if($p['sales'])<a class="ws-button ghost" href="{{ route('workshop.order.new') }}">طلب زبون جديد</a>@endif
    @if(!$p['admin'] && ($p['collect'] || $p['dispatch']))<a href="{{ route('workshop.orders') }}">فتح قائمة التجميع والتوصيل</a>@endif
@endsection
@if($employeeDesk)
    @section('workshop_heading')
        <div class="ws-row job-heading">
            <h1>@yield('title')</h1>
            <div class="job-font" role="group" aria-label="حجم الخط" data-employee="{{ auth()->id() }}" hidden>
                <span>حجم الخط</span>
                <button type="button" data-size="up" aria-label="تكبير الخط" title="تكبير الخط">+</button>
                <button type="button" data-size="reset" aria-label="استعادة الحجم الأساسي" title="استعادة الحجم الأساسي" dir="ltr">100%</button>
                <button type="button" data-size="down" aria-label="تصغير الخط" title="تصغير الخط">−</button>
                <span class="visually-hidden" role="status"></span>
            </div>
            @if(isset($activeGroup))
                <a class="job-back" href="{{ route('workshop.index', $filters) }}"><i class="mdi mdi-arrow-right" aria-hidden="true"></i> كل الفئات</a>
            @else
                @yield('actions')
            @endif
        </div>
    @endsection
@endif
@section('workshop_content')
@if(isset($tasks) && ($manager || $employeeDesk) && !isset($activeGroup))
    <section class="ws-row">
        @if(request()->attributes->get('workshopCutOnly'))
            <a class="ws-button" href="{{ route('workshop.bags') }}"><i class="mdi mdi-content-cut" aria-hidden="true"></i> أوامر القص</a>
        @else
            <a class="ws-button" href="{{ route('workshop.bags') }}"><i class="mdi mdi-qrcode-scan" aria-hidden="true"></i> حجز الطلبات واستلام الأكياس</a>
        @endif
        <p>تابع الشغل الجديد وسلّم الطلبات المنجزة من هنا.</p>
    </section>
@endif
@if($p['admin'] || in_array($view, ['help', 'answered'], true))
    @unless(isset($tasks))
        <nav class="ws-tabs" aria-label="أقسام المشغل">
            @php($tabs = isset($tickets) ? ['help'=>'بانتظار الرد', 'answered'=>'الردود السابقة'] : ['approvals'=>'بانتظار الاعتماد', 'reports'=>'سجل الإنجازات'])
            @foreach($tabs as $key => $label)
                <a href="{{ route('workshop.index', ['view' => $key]) }}" @if($view === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endunless
@elseif($employeeDesk && !isset($activeGroup))
    <nav class="job-tabs" aria-label="المهام والمتابعة">
        <a href="#tasks" aria-current="page"><span>المهام</span> <b>{{ $tasks->count() }}</b></a>
        <a href="#reports"><span>الإنجازات</span> <b>{{ $reports->total() }}</b></a>
        <a href="#help"><span>المساعدة</span> <b>{{ $tickets->total() }}</b></a>
    </nav>
@elseif(!$employeeDesk)
<div class="grid">
    <section><p>{{ $manager ? 'قطع بانتظار العمل أو التوزيع' : 'القطع المطلوبة منك' }}</p><div class="metric">{{ $tasks->count() }}</div></section>
    <section><p>سجل الإنجازات</p><a class="metric" href="#reports">{{ $reports->total() }}</a></section>
    <section><p>طلبات المساعدة</p>
        @if($tickets->total())<a class="metric" href="#help">{{ $tickets->total() }}</a>
        @else<div class="metric">0</div>@endif
    </section>
</div>
@endif
@if(isset($tickets) && ($p['follow'] || $employeeDesk || $tickets->count()))
<section id="help" class="stack">
    <h2>{{ $p['follow'] ? 'متابعة طلبات المساعدة' : 'أسئلتي وردود المتابعة' }}</h2>
    @forelse($tickets as $ticket)
        <div class="entry stack">
            <div class="ws-row"><b>{{ $ticket->name }} · {{ $ticket->name_ar }}</b> أمر #{{ $ticket->batch_id }} · {{ $ticket->label }}
                @if($ticket->order_id)
                    @if($p['follow'])
                        <a href="{{ route('workshop.order',$ticket->order_id) }}">الطلب #{{ $ticket->order_id }}</a>
                    @else
                        <span>الطلب #{{ $ticket->order_id }}</span>
                    @endif
                    <span>البند #{{ $ticket->line_id }}</span>
                @endif
                <span @class(['tag','warn'=>!$ticket->answered_at])>{{ $ticket->answered_at ? 'تم الرد' : 'بانتظار المتابعة' }}</span>
            </div>
            <p>القطع {{ implode('، ',json_decode($ticket->unit_ids,true)) }}</p>
            @if($ticket->details && $p['follow'])<div class="copy">{{ $ticket->details }}</div>@endif
            <div class="copy"><b>السؤال</b> · {{ $ticket->question }}</div>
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
        <p>{{ $employeeDesk ? 'لا توجد طلبات مساعدة حتى الآن.' : ($view === 'answered' ? 'لا توجد ردود سابقة.' : 'لا توجد طلبات مساعدة بانتظار الرد.') }}</p>
    @endforelse
    @include('inventory_sashes.workshop.pages',['pages'=>$tickets])
</section>
@endif
@isset($tasks)
<section @class(['stack' => !$manager, 'ws-distribution' => $manager]) id="tasks">
    @if($manager)
        @include('inventory_sashes.workshop.distribution')
    @else
        @if($employeeDesk)
            @include('inventory_sashes.workshop.employee-tasks')
        @else
            <p>لا توجد مهام مفتوحة حاليًا.</p>
        @endif
    @endif
    @if(!isset($activeGroup) && $stockStages->isNotEmpty())
        <details class="entry"><summary>سجّل إنجازًا من كمية غير موزّعة للمخزون</summary>
            <form action="{{ route('workshop.report') }}" method="post" class="fields">@csrf
                <input type="hidden" name="submission" value="{{ Str::uuid() }}">
                <label class="short">رقم الأمر<input required type="number" min="1" name="batch_id"></label>
                <label>المرحلة<select name="stage_id">@foreach($stockStages as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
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
                <p>أمر #{{ $report->batch_id }} · {{ $report->label }} @if(!$report->reviewed_at || $report->reviewer) · {{ $report->stand }} {{ $report->shelf }} @endif</p>
                <small>سجّله {{ $report->reporter }} · {{ $report->created_at }}
                    @if($report->reviewed_at && !$report->reviewer) · احتُسب تلقائيًا عند الإنجاز
                    @elseif($report->reviewed_at) · راجعه {{ $report->reviewer }} · {{ $report->reviewed_at }} @endif
                </small>
                @if($manager && $report->materials && json_decode($report->materials,true))
                    <details><summary>المواد المخصومة</summary>
                        @foreach(json_decode($report->materials,true) as $material)
                            <p>{{ $material['name'] }} · {{ $material['amount'] }} {{ $material['unit'] }} · الرصيد بعد الخصم {{ $material['after'] }}</p>
                        @endforeach
                    </details>
                @endif
            </div>
            @if($report->forwarded_at)
                <span>انتقلت القطعة إلى التطريز · <bdi>{{ $report->forwarded_at }}</bdi></span>
            @endif
            <span @class(['tag push','warn'=>$report->status==='pending','danger'=>$report->status==='rejected'])>
                {{ match ($report->status) {
                    'pending' => $report->forwarded_at ? 'بانتظار المراجعة المالية' : 'بانتظار الاعتماد',
                    'approved' => 'معتمد',
                    'rejected' => $report->forwarded_at ? 'رُفض الإنجاز' : 'أعيد للموظف',
                } }}
            </span>
            @if($p['admin'] && $report->status==='pending')
                <div class="ws-decisions">
                    <form method="post" data-confirm="اعتماد {{ $report->quantity }} قطعة للموظف {{ $report->name }} في مرحلة {{ $report->name_ar }}{{ $report->forwarded_at ? ' دون تغيير المرحلة الحالية' : ' وترحيلها' }}؟" action="{{ route('workshop.review',[$report->id,'approve']) }}">@csrf<button>اعتماد</button></form>
                    <form method="post" data-confirm="{{ $report->forwarded_at ? 'رفض إنجاز التخطيط دون إعادة القطعة من مرحلتها الحالية؟' : 'إعادة '.$report->quantity.' قطعة إلى '.$report->name.' دون اعتمادها؟' }}" action="{{ route('workshop.review',[$report->id,'reject']) }}">@csrf<button class="danger">{{ $report->forwarded_at ? 'رفض الإنجاز' : 'إعادة للموظف' }}</button></form>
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
