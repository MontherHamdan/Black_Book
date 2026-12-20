<div class="job-footer">
    <form method="post" action="{{ route('workshop.report') }}" class="job-done">
        @csrf
        @include('inventory_sashes.workshop.task', ['singlePiece' => $pile->count() === 1])
        <input type="hidden" name="submission" value="{{ Str::uuid() }}">
        @php
            $plain = $places->whereNull('order_id')->where('kind', 'plain');
            $destination = $place
                ?? ($line ? $places->firstWhere('order_id', $line->order_id) : null)
                ?? $plain->firstWhere('stand', 'السادة')
                ?? $plain->first();
        @endphp
        @if($destination)
            <input type="hidden" name="location_id" value="{{ $destination->id }}">
            <button type="submit"><i class="mdi mdi-check" aria-hidden="true"></i> تم</button>
        @else
            <p class="notice warn">لا يوجد رف متاح. تواصل مع المشرف لتحديد مكان القطعة.</p>
        @endif
    </form>
    <div class="job-meta">
        @if($line)<span class="job-ids">أمر #{{ $unit->batch_id }} @if($line->quantity === 1) · قطعة #{{ $unit->id }}@endif</span>@endif
        <details class="job-action">
            <summary><i class="mdi mdi-help-circle-outline" aria-hidden="true"></i> طلب مساعدة</summary>
            <form method="post" action="{{ route('workshop.help') }}" class="stack">
                @csrf
                <div class="job-context">
                    <strong>{{ $reference }} · {{ $stage }}</strong>
                    <div>{{ $unit->label }}</div>
                    @if($line)<div>قطعة #{{ $unit->id }}</div>@endif
                </div>
                @include('inventory_sashes.workshop.task', ['singlePiece' => $pile->count() === 1])
                <label>شو بدّه توضيح؟<textarea name="question" rows="3" required maxlength="2000" placeholder="اكتب سؤالك هنا"></textarea></label>
                <p>بعد الإرسال تتوقف المهمة لحين رد فريق المتابعة.</p>
                <button type="submit">إرسال طلب المساعدة</button>
            </form>
        </details>
    </div>
</div>
