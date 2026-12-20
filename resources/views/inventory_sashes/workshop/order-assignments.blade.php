<section class="od-assign" aria-labelledby="assignment-title">
    <div>
        <h2 id="assignment-title"><i class="mdi mdi-account-multiple-outline" aria-hidden="true"></i> توزيع الطلب</h2>
        <small>تظهر المهمة للموظف عند وصول القطعة لمرحلته.</small>
    </div>
    <form method="post" action="{{ route('workshop.order.assign', $order->id) }}" class="fields">
        @csrf
        @method('PUT')
        @foreach($assignmentStages as $id => $stage)
            <label>موظف {{ $stage['role'] }}
                <select name="workers[{{ $id }}]" @disabled($stage['workers']->isEmpty())>
                    <option value="">{{ $stage['workers']->isEmpty() ? 'لا يوجد موظف متاح' : 'بدون تعيين تلقائي' }}</option>
                    @foreach($stage['workers'] as $person)
                        <option value="{{ $person->id }}" @selected($person->id === $stage['selected'])>{{ $person->name }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        @if($assignmentStages->contains(fn ($stage) => $stage['workers']->isNotEmpty()))
            <button type="submit"><i class="mdi mdi-check" aria-hidden="true"></i> حفظ التوزيع</button>
        @elseif($p['admin'])
            <a href="{{ route('workshop.staff') }}">إضافة موظف للمرحلة</a>
        @endif
    </form>
    @foreach($assignmentStages as $stage)
        @if($stage['otherWorkers']->isNotEmpty())
            <small class="od-assigned">يتولى {{ $stage['role'] }} حاليًا {{ $stage['otherWorkers']->join('، ') }}. اختيار موظف جديد ينقل إليه القطع المفتوحة في هذه المرحلة.</small>
        @endif
    @endforeach
</section>
