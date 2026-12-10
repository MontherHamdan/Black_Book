@if(auth()->user()->canManageOrders())
    @include('admin.order.partials.inline-note', [
        'action' => $field === 'decoration_note'
            ? route('orders.updateDecorationNote', $order)
            : route('orders.updateOrderNote', [$order, $field]),
        'value' => $order->{$field},
        'version' => hash('sha256', (string) $order->{$field}),
        'limit' => $field === 'decoration_note' ? 255 : null,
    ])
@else
    <div class="note-box auto-dir" dir="auto" style="white-space: pre-wrap;">{{ filled($order->{$field}) ? $order->{$field} : 'لا توجد ملاحظات حتى الآن.' }}</div>
@endif
