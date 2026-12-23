@php
    $ticket = $jobLines->keys()->map(fn ($id) => $tickets->get($stage.'-'.$id))->filter()->sortByDesc('id')->first();
    $retry = (string) old('job_id') === (string) $unit->id;
@endphp
@if($ticket)
    <div @class(['notice', 'warn' => !$ticket->answered_at])>
        <b>{{ $ticket->answered_at ? 'رد المتابعة' : 'بانتظار رد المتابعة' }}@if($jobLines->count() > 1) · البند #{{ $ticket->line_id }}@endif</b>
        <div class="copy">{{ $ticket->question }}</div>
        @if($ticket->answered_at)
            <strong class="copy">{{ $ticket->answer }}</strong>
        @else
            <small>يمكنك تسليم باقي الطلبات لحين وصول الرد.</small>
        @endif
    </div>
@endif
@unless($unit->help_id)
    <details @if($retry) open @endif>
        <summary class="ws-button ghost">
            <i class="mdi mdi-help-circle-outline" aria-hidden="true"></i> طلب مساعدة
        </summary>
        <form method="post" action="{{ route('workshop.bags.help') }}" class="stack">
            @csrf
            <input type="hidden" name="stage_id" value="{{ $stage }}">
            <input type="hidden" name="job_id" value="{{ $unit->id }}">
            @if($jobLines->count() > 1)
                <label>البند المعني بالسؤال
                    <select name="line_id" required>
                        <option value="">اختر البند من تفاصيل التنفيذ</option>
                        @foreach($jobLines as $id => $items)
                            <option value="{{ $id }}" @selected($retry && old('line_id') == $id)>البند #{{ $id }} · {{ $items->first()->label }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <input type="hidden" name="line_id" value="{{ $unit->line_id }}">
            @endif
            <label>سؤالك لفريق المتابعة عن الطلب #{{ $unit->order_id }}
                <textarea name="question" required maxlength="2000" rows="2" placeholder="مثلاً، هل أكتب الاسم كاملًا على الوشاح؟">{{ $retry ? old('question') : '' }}</textarea>
            </label>
            <div class="ws-row">
                <button type="submit">إرسال طلب المساعدة</button>
                <small>يتوقف تسليم هذا المنتج حتى يرد فريق المتابعة.</small>
            </div>
        </form>
    </details>
@endunless
