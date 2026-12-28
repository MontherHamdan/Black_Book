<section id="flow-panel" class="tab-pane active ws-flow" role="tabpanel" aria-labelledby="flow-tab" tabindex="0">
    @php
        $columns = ['cut'=>'القص', 'sew'=>'الخياطة', 'stock'=>'المخزون الفعلي', 'reserved'=>'محجوز سادة',
            'free'=>'المتاح للبيع', 'plan'=>'التخطيط', 'embroidery'=>'التطريز', 'shelf'=>'مطرّز على الرف', 'collect'=>'التجميع'];
        if ($flow->sum('other')) $columns['other'] = 'مراحل أخرى';
        $filters = ['cut'=>'القص', 'sew'=>'الخياطة', 'plan'=>'التخطيط', 'embroidery'=>'التطريز', 'collect'=>'التجميع'];
    @endphp
    <div class="ws-row">
        <h2>حركة المنتجات</h2>
        <input class="push" type="search" data-flow-search placeholder="ابحث بالمنتج أو اللون أو المواصفات" aria-label="بحث في مراحل الإنتاج">
    </div>
    <div class="flow-filters" role="group" aria-label="عرض منتجات المرحلة">
        <button type="button" data-filter="" aria-pressed="true">كل المنتجات <b>{{ $flow->count() }}</b></button>
        @foreach($filters as $key => $caption)
            <button type="button" data-filter="{{ $key }}" aria-pressed="false">{{ $caption }} <b>{{ $flow->sum($key) }}</b></button>
        @endforeach
    </div>
    <p>اضغط على العدد لعرض التفاصيل. المخزون الفعلي يشمل السادة المحجوزة، والتجميع يشمل السادة المحجوزة والمطرّز الجاهز على الرف.</p>
    <div class="flow-table" style="--columns:{{ count($columns) }}">
        <div class="flow-grid flow-head">
            <span>المنتج والمواصفات</span>
            @foreach($columns as $key => $caption)<span data-col="{{ $key }}">{{ $caption }}</span>@endforeach
        </div>
        @foreach($flow as $row)
            <div class="flow-row">
                <div class="flow-grid">
                    <b>{{ $row['label'] }}</b>
                    @foreach($columns as $key => $caption)
                        <button type="button" data-col="{{ $key }}" data-caption="{{ $caption }}" aria-expanded="false"
                                aria-label="{{ $caption }} · {{ $row['label'] }} · {{ $row[$key] }}"
                                aria-controls="flow-list-{{ $loop->parent->index }}" @disabled(!$row[$key])>{{ $row[$key] }}</button>
                    @endforeach
                </div>
                <div class="flow-list nest" id="flow-list-{{ $loop->index }}" hidden>
                    <strong></strong>
                    @foreach($row['details'] as $detail)
                        <div class="ws-row" data-kind="{{ $detail['kind'] }}">
                            <b class="tag">{{ $detail['qty'] }} قطعة</b>
                            @if($detail['order'])
                                <a href="{{ route('workshop.order', $detail['order']) }}">طلب #{{ $detail['order'] }}</a>
                            @else
                                <span>دفعة #{{ $detail['batch'] }}</span>
                            @endif
                            <span>{{ $detail['stage'] ?: $columns[$detail['kind']] }}</span>
                            @if($detail['status'])<span>{{ $detail['status'] }}</span>@endif
                            @if($detail['worker'])<span>{{ $detail['worker'] }}</span>@endif
                            @if($detail['place'])<span><i class="mdi mdi-map-marker-outline"></i> {{ $detail['place'] }}</span>@endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    <p role="status" data-flow-empty @if($flow->isNotEmpty()) hidden @endif>لا توجد قطع مطابقة حاليًا.</p>
</section>
@push('scripts')
<script>
(() => {
    const panel = document.querySelector('#flow-panel');
    const rows = [...panel.querySelectorAll('.flow-row')];
    const filters = panel.querySelectorAll('[data-filter]');
    const search = panel.querySelector('[data-flow-search]');
    const normalize = value => value.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/[ـً-ٰٟ]/g, '').trim();
    let filter = '';
    const refresh = () => {
        const query = normalize(search.value);
        for (const row of rows) {
            row.hidden = !normalize(row.querySelector('b').textContent).includes(query)
                || !!(filter && row.querySelector('[data-col="'+filter+'"]').disabled);
        }
        panel.querySelector('[data-flow-empty]').hidden = rows.some(row => !row.hidden);
    };
    filters.forEach(button => button.addEventListener('click', () => {
        filter = button.dataset.filter;
        filters.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
        panel.querySelectorAll('[data-col]').forEach(b => b.classList.toggle('focus-col', b.dataset.col === filter));
        panel.querySelectorAll('button[aria-expanded=true]').forEach(b => b.click());
        refresh();
    }));
    search.addEventListener('input', refresh);
    const includes = {stock: ['free', 'reserved'], collect: ['reserved', 'shelf']};
    for (const row of rows) {
        const list = row.querySelector('.flow-list');
        const cells = row.querySelectorAll('button[data-col]');
        cells.forEach(cell => cell.addEventListener('click', () => {
            const open = cell.getAttribute('aria-expanded') !== 'true';
            cells.forEach(b => b.setAttribute('aria-expanded', String(open && b === cell)));
            list.hidden = !open;
            list.querySelector('strong').textContent = cell.dataset.caption + ' · ' + cell.textContent;
            const kinds = includes[cell.dataset.col] || [cell.dataset.col];
            list.querySelectorAll('[data-kind]').forEach(item => item.hidden = !kinds.includes(item.dataset.kind));
        }));
    }
})();
</script>
@endpush
