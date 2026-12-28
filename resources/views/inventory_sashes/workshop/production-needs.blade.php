<section id="needs-panel" class="tab-pane ws-needs" role="tabpanel" aria-labelledby="needs-tab" tabindex="0">
    <h2>احتياج الطلبات قبل بدء العمل</h2>
    @if($needs->isEmpty())
        <p>لا توجد طلبات مفتوحة. يمكنك إنشاء أمر إنتاج للمخزون.</p>
    @else
        @php
            $displayTotals = ['missing' => $needs->sum('toProduce')] + $totals;
            $metrics = [
                'demand' => ['المطلوب', 'clipboard-list-outline'],
                'ready' => ['متوفر للطلبات', 'package-variant-closed'],
                'missing' => ['ناقص للإنتاج', $displayTotals['missing'] ? 'alert-circle-outline' : 'check-circle-outline'],
            ];
            $shortCount = $needs->where('toProduce', '>', 0)->count();
        @endphp
        <dl class="ws-needs-summary">
            @foreach($metrics as $key => [$title, $icon])
                <div @class(['ws-shortage' => $key === 'missing' && $displayTotals['missing']])>
                    <dt><i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>{{ $title }}</dt>
                    <dd>{{ $displayTotals[$key] }} <span>{{ $displayTotals[$key] >= 3 && $displayTotals[$key] <= 10 ? 'قطع' : 'قطعة' }}</span></dd>
                </div>
            @endforeach
        </dl>
        <p>نحسب الناقص بعد خصم القطع المتوفرة وأوامر الإنتاج المطابقة. تظهر الكميات التي تغطّيها الأوامر الحالية تحت كل صنف.</p>

        <div class="ws-row ws-needs-tools" hidden>
            <div role="group" aria-label="تصفية الأصناف حسب النقص">
                <button type="button" data-filter="all" aria-pressed="true">كل الأصناف <span>({{ $needs->count() }})</span></button>
                <button type="button" data-filter="missing" aria-pressed="false">فيها نقص <span>({{ $shortCount }})</span></button>
                <button type="button" data-filter="covered" aria-pressed="false">مغطّاة <span>({{ $needs->count() - $shortCount }})</span></button>
            </div>
            <label class="push">
                <i class="mdi mdi-magnify" aria-hidden="true"></i>
                <input type="search" placeholder="المنتج أو اللون أو المواصفات" aria-label="ابحث بالمنتج أو اللون أو المواصفات">
            </label>
        </div>
        <table class="ws-needs-table" aria-label="احتياج كل صنف بالقطع">
            <thead>
                <tr>
                    <th scope="col">المنتج والمواصفات</th>
                    <th scope="col">المطلوب</th>
                    <th scope="col">متوفر للطلبات</th>
                    <th scope="col">ناقص للإنتاج</th>
                    <th scope="col">الإجراء</th>
                </tr>
            </thead>
            <tbody>
                @foreach($needs as $row)
                    @php
                        $line = $row['line'];
                        $missing = $row['toProduce'];
                    @endphp
                    <tr data-coverage="{{ $missing ? 'missing' : 'covered' }}">
                        <th scope="row">
                            <strong>{{ $row['name'] }}</strong>
                            @if($row['details'])<small>{{ $row['details'] }}</small>@endif
                            @foreach($row['working'] as $stage => $amount)
                                <small>{{ $stage }} · {{ $amount }} قطعة</small>
                            @endforeach
                        </th>
                        <td data-label="المطلوب">{{ $row['demand'] }}</td>
                        <td data-label="متوفر للطلبات">{{ $row['ready'] }}</td>
                        <td data-label="ناقص للإنتاج">
                            @if($missing)<strong class="ws-shortage">{{ $missing }}</strong>@else<span class="muted">0</span>@endif
                        </td>
                        <td>
                            @if($row['toProduce'])
                                <a href="{{ route('workshop.production.new', ['line'=>$line->id]) }}" class="ws-button ghost"
                                   aria-label="فتح أمر {{ $row['firstStage'] ?? 'إنتاج' }} لتغطية {{ $row['toProduce'] }} قطعة ناقصة من {{ $line->label }}">
                                    فتح أمر {{ $row['firstStage'] ?? 'إنتاج' }} ({{ $row['toProduce'] }})
                                </a>
                            @elseif($row['missing'])
                                <span class="ws-covered">تغطّيه أوامر قائمة</span>
                            @else
                                <span class="ws-covered"><i class="mdi mdi-check-circle-outline" aria-hidden="true"></i> لا يلزم أمر جديد</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="ws-no-needs" role="status" hidden>لا توجد أصناف مطابقة. جرّب تغيير البحث أو الفلتر.</p>
    @endif
</section>

@if($needs->isNotEmpty())
    @push('scripts')
        <script>
        (() => {
            const panel = document.getElementById('needs-panel');
            const tools = panel.querySelector('.ws-needs-tools');
            const search = tools.querySelector('input');
            const filters = tools.querySelectorAll('button');
            const rows = [...panel.querySelectorAll('[data-coverage]')];
            const normalize = text => text.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/[ً-ْ]/g, '');
            const labels = rows.map(row => normalize(row.cells[0].textContent));
            function filter() {
                const selected = tools.querySelector('[aria-pressed="true"]').dataset.filter;
                const words = normalize(search.value.trim()).split(/\s+/);
                rows.forEach((row, index) => {
                    row.hidden = (selected !== 'all' && row.dataset.coverage !== selected)
                        || !words.every(word => labels[index].includes(word));
                });
                panel.querySelector('.ws-no-needs').hidden = rows.some(row => !row.hidden);
            }
            filters.forEach(button => button.addEventListener('click', () => {
                filters.forEach(item => item.setAttribute('aria-pressed', item === button));
                filter();
            }));
            search.addEventListener('input', filter);
            tools.hidden = false;
            filter();
        })();
        </script>
    @endpush
@endif
