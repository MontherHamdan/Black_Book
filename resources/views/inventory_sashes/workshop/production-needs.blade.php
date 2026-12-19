<section id="needs-panel" class="tab-pane active ws-needs" role="tabpanel" aria-labelledby="needs-tab" tabindex="0">
    <h2>إجمالي القطع في الطلبات المفتوحة</h2>
    @if($needs->isEmpty())
        <p>لا توجد طلبات مفتوحة. يمكنك إنشاء أمر إنتاج للمخزون.</p>
    @else
        @php
            $metrics = [
                'demand' => ['المطلوب', 'clipboard-list-outline'],
                'ready' => ['جاهز أو محجوز', 'package-variant-closed'],
                'working' => ['قيد الإنتاج', 'progress-clock'],
                'missing' => ['يحتاج أمر إنتاج', $totals['missing'] ? 'alert-circle-outline' : 'check-circle-outline'],
            ];
            $shortCount = $needs->where('missing', '>', 0)->count();
        @endphp
        <dl class="ws-needs-summary">
            @foreach($metrics as $key => [$title, $icon])
                <div @class(['ws-shortage' => $key === 'missing' && $totals['missing']])>
                    <dt><i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>{{ $title }}</dt>
                    <dd>{{ $totals[$key] }} <span>{{ $totals[$key] >= 3 && $totals[$key] <= 10 ? 'قطع' : 'قطعة' }}</span></dd>
                </div>
            @endforeach
        </dl>
        <p>افتح أمرًا للناقص فقط. نخصم من المطلوب القطع الجاهزة والمحجوزة وما هو قيد الإنتاج. قد تحتاج القطع المحجوزة إلى تطريز أو تجميع.</p>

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
                    <th scope="col">جاهز أو محجوز</th>
                    <th scope="col">قيد الإنتاج</th>
                    <th scope="col">الناقص</th>
                    <th scope="col">الإجراء</th>
                </tr>
            </thead>
            <tbody>
                @foreach($needs as $row)
                    @php
                        $line = $row['line'];
                        $missing = $row['missing'];
                    @endphp
                    <tr data-coverage="{{ $missing ? 'missing' : 'covered' }}">
                        <th scope="row">
                            <strong>{{ $row['name'] }}</strong>
                            @if($row['details'])<small>{{ $row['details'] }}</small>@endif
                        </th>
                        <td data-label="المطلوب">{{ $row['demand'] }}</td>
                        <td data-label="جاهز أو محجوز">{{ $row['ready'] }}</td>
                        <td class="ws-working">
                            <div data-label="قيد الإنتاج">{{ $row['inProduction'] }}</div>
                            @if($row['working'])
                                <small>
                                    @foreach($row['working'] as $stage => $count)
                                        <span>@if(count($row['working']) > 1){{ $count }} في @endif{{ $stage }}</span>
                                    @endforeach
                                </small>
                            @endif
                        </td>
                        <td data-label="الناقص">
                            @if($missing)<strong class="ws-shortage">{{ $missing }}</strong>@else<span class="muted">0</span>@endif
                        </td>
                        <td>
                            @if($missing)
                                <a href="{{ route('workshop.production.new', ['line'=>$line->id]) }}" class="ws-button ghost"
                                   aria-label="فتح أمر {{ $row['firstStage'] ?? 'إنتاج' }} لتغطية {{ $missing }} قطعة ناقصة من {{ $line->label }}">
                                    فتح أمر {{ $row['firstStage'] ?? 'إنتاج' }}
                                </a>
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
