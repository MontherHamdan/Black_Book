@foreach($pages[$key] as $pile)
    @php($unit = $pile->first())
    @php($line = $lines->get($unit->line_id))
    @php($place = $places->get($unit->location_id))
    <div class="panel stack">
        <div class="ws-row">
            <b>أمر #{{ $unit->batch_id }}</b> · {{ $pile->count() }} قطعة
            @if($manager)
                <span @class(['tag', 'warn' => !$unit->worker_id])>{{ $unit->name ?: 'بانتظار التوزيع' }}</span>
                @unless($line)<span>للمخزون</span>@endunless
            @endif
            @if($line) طلب #{{ $line->order_id }} · قطعة #{{ $unit->id }} @endif
            @if($place)<span class="push">من {{ $place->stand }} {{ $place->shelf }}</span>@endif
        </div>
        @if($line?->details)<div class="copy">{{ $line->details }}</div>@endif
        @if($line?->attachment)<a target="_blank" rel="noopener" href="{{ route('workshop.file',$unit->line_id) }}">عرض الصورة المرفقة</a>@endif
        @foreach(json_decode($line?->images ?? '[]') as $index => $image)
            <a href="{{ route('workshop.file',[$line->id,'image'=>$index]) }}" target="_blank" rel="noopener">عرض صورة · {{ $image->label }}</a>
        @endforeach
        @if(!$manager || $unit->worker_id || $team->isNotEmpty())
            @if($manager)
                <form method="post" class="fields ws-assign" action="{{ route('workshop.assign') }}">@csrf
                    <label>{{ $unit->worker_id ? 'الموظف المسؤول' : 'الموظف' }}
                        <select name="worker_id" @required(!$unit->worker_id)>
                            @unless($unit->worker_id)<option value="">اختر الموظف</option>@endunless
                            @foreach($team as $worker)
                                <option value="{{ $worker->id }}" @selected($unit->worker_id === $worker->id)>{{ $worker->name }}</option>
                            @endforeach
                            @if($unit->worker_id)<option value="">إلغاء التعيين وإعادة القطع للتوزيع</option>@endif
                        </select>
                    </label>
                    @include('inventory_sashes.workshop.task')
                    <button @class(['ghost' => $unit->worker_id])>{{ $unit->worker_id ? 'تحديث التوزيع' : 'تأكيد التوزيع' }}</button>
                </form>
                <details><summary>تسجيل إنجاز بالنيابة عن الموظف</summary>
            @endif
            <form action="{{ route('workshop.report') }}" method="post" class="fields">@csrf
                <input type="hidden" name="submission" value="{{ Str::uuid() }}">
                @include('inventory_sashes.workshop.task')
                @if($manager && !$unit->worker_id)
                    <label>من أنجز العمل؟<select required name="worker_id"><option value="">اختر الموظف</option>
                    @foreach($team as $worker)<option value="{{ $worker->id }}">{{ $worker->name }}</option>@endforeach
                    </select></label>
                @endif
                @include('inventory_sashes.workshop.destination',['orderId'=>$line?->order_id])
                <button>تسجيل الإنجاز</button>
            </form>
            @if($manager)</details>@endif
        @endif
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
