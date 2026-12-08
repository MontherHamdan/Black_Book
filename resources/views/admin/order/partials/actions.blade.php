<div class="d-inline-flex align-items-center gap-2">
    @if (auth()->user()->canEditOrderDetails())
        <a href="{{ route('orders.show', $order) }}" class="btn btn-sm btn-outline-primary text-nowrap"
            aria-label="تعديل الطلب {{ $order->id }}">
            <i class="fas fa-edit me-1" aria-hidden="true"></i> تعديل
        </a>
    @endif
    <div class="dropdown">
        <button type="button" class="btn btn-sm btn-link dropdown-toggle" id="dropdownMenuButton{{ $order->id }}"
            data-bs-toggle="dropdown"
            data-bs-popper-config='{"strategy":"fixed","modifiers":[{"name":"computeStyles","options":{"adaptive":false}}]}'
            aria-expanded="false" aria-label="إجراءات الطلب {{ $order->id }}">
            <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdownMenuButton{{ $order->id }}">
            @if (auth()->user()->canDeleteOrders())
                <li>
                    <button class="dropdown-item text-danger delete-order" data-id="{{ $order->id }}">
                        <i class="fas fa-trash me-2"></i>حذف
                    </button>
                </li>
            @endif
            <li>
                <button class="dropdown-item btn-add-note" data-order-id="{{ $order->id }}"
                    data-bs-toggle="modal" data-bs-target="#addNoteModal">
                    <i class="fas fa-sticky-note me-2"></i>إضافة ملاحظة
                </button>
            </li>
        </ul>
    </div>
</div>
