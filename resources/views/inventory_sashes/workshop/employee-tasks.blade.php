<h2 class="visually-hidden">القطع المطلوبة منك · {{ $tasks->count() }} قطعة</h2>
@if($tasks->isEmpty())
    <div class="job-empty">
        <i class="mdi mdi-check-circle-outline" aria-hidden="true"></i>
        @if(config('workshop.self_service', true))
            <h2>لا توجد مهام موزّعة بالطريقة السابقة</h2>
            <a href="{{ route('workshop.bags') }}">{{ request()->attributes->get('workshopCutOnly') ? 'متابعة أوامر القص' : 'افتح الحجز والأكياس لمتابعة الطلبات الجديدة' }}</a>
        @else
            <h2>لا توجد مهام جاهزة الآن</h2>
            <p>تظهر القطع هنا عندما تصل إلى مرحلتك وتُسند إليك.</p>
        @endif
    </div>
@elseif(!$activeGroup)
    @include('inventory_sashes.workshop.employee-categories')
@else
    @php
        $page = $pages[$activeGroup];
        $pile = $page->first();
        $unit = $pile->first();
        $line = $lines->get($unit->line_id);
        $place = $places->get($unit->location_id);
        $card = $taskCards->get($unit->line_id);
        $stage = preg_replace('/\s*\(تجريبي\)$/u', '', $unit->name_ar);
        $reference = $line ? 'طلب #'.$line->order_id : 'أمر #'.$unit->batch_id;
    @endphp
    @if($page->hasPages())
        <nav class="job-nav" aria-label="التنقل بين مهام الفئة">
            @if($page->onFirstPage())
                <span aria-disabled="true">السابق</span>
            @else
                <a href="{{ $page->previousPageUrl() }}" rel="prev"><i class="mdi mdi-chevron-right" aria-hidden="true"></i> السابق</a>
            @endif
            <b>{{ $page->currentPage() }} من {{ $page->total() }}</b>
            @if($page->hasMorePages())
                <a href="{{ $page->nextPageUrl() }}" rel="next">التالي <i class="mdi mdi-chevron-left" aria-hidden="true"></i></a>
            @else
                <span aria-disabled="true">التالي</span>
            @endif
        </nav>
    @endif
    <article class="job-card">
        <header class="job-summary">
            <h2>{{ $reference }}</h2>
            @if($stages->count() > 1)<span class="job-stage">{{ $stage }}</span>@endif
            @if(!$line)
                <b class="job-count">{{ $pile->count() }} {{ $pile->count() >= 3 && $pile->count() <= 10 ? 'قطع' : 'قطعة' }}</b>
            @elseif($line->quantity > 1)
                <span class="job-ids">قطعة #{{ $unit->id }}</span>
            @endif
            @if($place)
                <span class="job-location"><i class="mdi mdi-map-marker-outline" aria-hidden="true"></i> من {{ $place->stand }} {{ $place->shelf }}</span>
            @endif
        </header>
        @if($line)
            @include('inventory_sashes.workshop.employee-product')
        @else
            <div class="job-stock"><b>{{ $unit->label }}</b></div>
        @endif
        @include('inventory_sashes.workshop.employee-actions')
    </article>
    <dialog class="job-dialog" aria-labelledby="job-dialog-title">
        <div class="job-dialog-top">
            <h2 id="job-dialog-title"></h2>
            <button type="button" class="ghost" data-dismiss-job aria-label="إغلاق"><i class="mdi mdi-close" aria-hidden="true"></i></button>
        </div>
        <div data-job-body></div>
    </dialog>
@endif
