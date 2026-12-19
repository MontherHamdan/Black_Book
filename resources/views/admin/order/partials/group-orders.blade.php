@php
    $position = $groupOrders->search(fn ($member) => $member->is($order));
    $previous = $position === false ? null : $groupOrders->get($position - 1);
    $next = $position === false ? null : $groupOrders->get($position + 1);
@endphp

<div class="modal fade" id="groupOrdersModal" tabindex="-1" dir="rtl"
    aria-labelledby="groupOrdersTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header gap-3">
                <div>
                    <h5 class="modal-title fw-bold" id="groupOrdersTitle">طلبات المجموعة ({{ $groupOrders->count() }})</h5>
                    <div class="text-break mt-1">{{ $groupNameHeader }}</div>
                </div>
                <button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button>
            </div>
            <nav class="modal-body p-0 list-group list-group-flush" aria-label="التنقل بين طلبات المجموعة">
                @forelse ($groupOrders as $member)
                    @php($isCurrent = $member->is($order))
                    <a class="list-group-item d-flex align-items-center gap-2 px-3 py-3 {{ $isCurrent ? '' : 'list-group-item-action' }}"
                        @if ($isCurrent) aria-current="page" @else href="{{ route('orders.show', $member->id) }}" @endif>
                        <bdi dir="ltr" class="fw-bold">#{{ $member->id }}</bdi>
                        <span class="flex-grow-1 text-break"><bdi>{{ $member->username_ar ?: ($member->username_en ?: 'بدون اسم') }}</bdi></span>
                        @if ($isCurrent)
                            <span class="badge rounded-pill">الطلب الحالي</span>
                        @else
                            <small class="text-nowrap">{{ $statusConfig[$member->status]['label'] ?? $member->status }}</small>
                            <i class="fas fa-chevron-left fa-xs text-muted" aria-hidden="true"></i>
                        @endif
                    </a>
                @empty
                    <div class="p-4 text-center text-muted">لا توجد طلبات متاحة في هذه المجموعة.</div>
                @endforelse
            </nav>
            @if ($previous || $next)
                <div class="modal-footer justify-content-between">
                    @if ($previous)
                        <a class="btn btn-sm btn-outline-primary rounded-pill px-2 px-sm-3" rel="prev"
                            href="{{ route('orders.show', $previous->id) }}">
                            <i class="fas fa-arrow-right" aria-hidden="true"></i> السابق <bdi dir="ltr">#{{ $previous->id }}</bdi>
                        </a>
                    @endif
                    @if ($next)
                        <a class="btn btn-sm btn-outline-primary rounded-pill px-2 px-sm-3" rel="next" style="margin-inline-start: auto"
                            href="{{ route('orders.show', $next->id) }}">
                            التالي <bdi dir="ltr">#{{ $next->id }}</bdi> <i class="fas fa-arrow-left" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>

<script>
    document.getElementById('groupOrdersModal').addEventListener('shown.bs.modal', function () {
        this.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'center', behavior: 'instant' });
    });
</script>
