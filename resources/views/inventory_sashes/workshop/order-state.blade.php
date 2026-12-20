@php
    $statusLabel = \App\Services\InventorySashes\WorkshopOrderStatus::options()[$order->status]['label'];
    $canChangeStatus = \App\Services\InventorySashes\WorkshopOrders::canChangeStatus($order, $p, auth()->id());
@endphp
<div class="ws-order-state">
    <span>حالة الطلب</span>
    @if($canChangeStatus)
        <button type="button" class="ws-state-pill" data-state="{{ $order->status }}"
                data-status-url="{{ route('workshop.order.status', $order->id) }}" data-order="{{ $order->id }}"
                aria-haspopup="dialog" aria-controls="ws-status-dialog" aria-label="تغيير حالة الطلب #{{ $order->id }}، الحالية {{ $statusLabel }}">
            {{ $statusLabel }} <i class="mdi mdi-pencil-outline" aria-hidden="true"></i>
        </button>
    @else
        <strong class="ws-state-pill" data-state="{{ $order->status }}">{{ $statusLabel }}</strong>
    @endif
</div>
@if($canChangeStatus)
    @once
        <dialog id="ws-status-dialog" aria-labelledby="ws-status-title">
            <form method="post">
                @csrf
                @method('PATCH')
                <input type="hidden" name="previous_status">
                <h2 id="ws-status-title">تغيير حالة الطلب <bdi dir="ltr"></bdi></h2>
                <p>الحالة الحالية <strong></strong></p>
                <div class="ws-state-options">
                    @foreach(\App\Services\InventorySashes\WorkshopOrderStatus::manual($p) as $value => $option)
                        <label>
                            <input type="radio" name="status" value="{{ $value }}" required>
                            {{ $option['label'] }}
                        </label>
                    @endforeach
                </div>
                @if($p['collect'])
                    <p>تغيير الحالة لا يسجّل جمع القطع ولا يرسل الطلب لشركة التوصيل. تتحدّث الجاهزية تلقائيًا مع تقدّم القطع.</p>
                @else
                    <p>تتحدّث الجاهزية تلقائيًا حسب القطع. اختر «قيد التجهيز» لاستئناف المتابعة التلقائية بعد التأجيل. الشحن يحتاج إلى تأكيد منفصل.</p>
                @endif
                <div class="ws-row">
                    <button type="submit">حفظ الحالة</button>
                    <button type="button" class="ghost">إلغاء</button>
                </div>
            </form>
        </dialog>
        @push('scripts')
            <script>
                (() => {
                    const dialog = document.getElementById('ws-status-dialog');
                    const form = dialog.querySelector('form');
                    const submit = form.querySelector('[type=submit]');
                    const previous = form.elements.previous_status;
                    const selection = form.elements.status;
                    form.addEventListener('change', () => {
                        submit.disabled = !selection.value || selection.value === previous.value;
                    });
                    dialog.querySelector('[type=button]').addEventListener('click', () => dialog.close());
                    document.querySelectorAll('[data-status-url]').forEach(trigger => {
                        trigger.addEventListener('click', () => {
                            form.action = trigger.dataset.statusUrl;
                            previous.value = trigger.dataset.state;
                            dialog.querySelector('bdi').textContent = '#' + trigger.dataset.order;
                            dialog.querySelector('strong').textContent = trigger.textContent.trim();
                            for (const radio of selection) radio.checked = radio.value === previous.value;
                            submit.disabled = true;
                            dialog.showModal();
                        });
                    });
                })();
            </script>
        @endpush
    @endonce
@endif
