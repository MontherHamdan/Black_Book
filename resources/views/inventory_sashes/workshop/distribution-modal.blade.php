<dialog class="dist-split" id="dist-split" dir="rtl" aria-labelledby="dist-title" aria-describedby="dist-product">
    <form method="post" action="{{ route('workshop.assign-split') }}">
        @csrf
        <input type="hidden" name="stage_id">
        <input type="hidden" name="variant">
        <input type="hidden" name="snapshot">
        <div class="dist-split-head">
            <div class="ws-row">
                <h2 id="dist-title">توزيع العمل</h2>
                <span class="dist-split-stage" data-stage-name></span>
                <button class="ghost push" type="button" data-close aria-label="إغلاق"><i class="mdi mdi-close" aria-hidden="true"></i></button>
            </div>
            <p id="dist-product"></p>
            <div class="dist-totals" aria-live="polite" aria-atomic="true">
                <div>المتاح<strong data-available></strong></div>
                <div>الموزّع الآن<strong data-total></strong></div>
                <div data-balance><span data-label>المتبقي بدون توزيع</span><strong data-left></strong></div>
            </div>
        </div>
        <div class="dist-split-body">
            <p>اكتب حصة كل موظف واترك باقي الخانات فارغة.</p>
            <p data-fifo hidden>تُوزَّع طلبات الزبائن من الأقدم للأحدث بترتيب الموظفين أدناه.</p>
            <div data-team></div>
        </div>
        <div class="dist-split-footer">
            <div class="dist-warning" role="alert" hidden></div>
            <div class="ws-row">
                <button type="submit" disabled>تأكيد التوزيع</button>
                <button type="button" class="ghost" data-close>إلغاء</button>
            </div>
        </div>
    </form>
</dialog>
@foreach($workers->only($stageCounts->keys()) as $stageId => $team)
    <template id="dist-team-{{ $stageId }}">
        @foreach($team as $member)
            <div class="dist-person">
                <label for="dist-qty-{{ $member->id }}">{{ $member->name }}</label>
                <input type="text" inputmode="numeric" autocomplete="off" placeholder="0" dir="ltr"
                       id="dist-qty-{{ $member->id }}" name="allocations[{{ $member->id }}]">
                <button type="button" class="ghost" data-fill aria-label="أعطِ الباقي إلى {{ $member->name }}">أعطه الباقي</button>
            </div>
        @endforeach
    </template>
@endforeach
<script src="{{ asset('js/workshop-distribution.js') }}?v={{ filemtime(public_path('js/workshop-distribution.js')) }}" defer></script>
