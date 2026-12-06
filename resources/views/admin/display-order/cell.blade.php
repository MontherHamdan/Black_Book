<td class="text-center align-middle">
    @if ($reordering)
        <div class="d-inline-flex align-items-center gap-2">
            <span class="display-order-handle d-none text-muted p-2" title="اسحب لتغيير الترتيب" aria-hidden="true">
                <i class="fas fa-grip-vertical"></i>
            </span>
            <span class="badge bg-primary fs-6" data-position>{{ $position }}</span>
            <div class="btn-group">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-move="up"
                    aria-label="رفع {{ $itemLabel }}" @disabled($position === 1)>
                    <i class="fas fa-arrow-up" aria-hidden="true"></i>
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-move="down"
                    aria-label="تنزيل {{ $itemLabel }}" @disabled($position === $itemCount)>
                    <i class="fas fa-arrow-down" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    @else
        {{ $position }}
    @endif
</td>
