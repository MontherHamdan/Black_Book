@if ($order->product_question)
<div class="note-box my-3" dir="rtl" style="text-align: right;">
    <strong class="d-block mb-1 text-primary">تخصيص المنتج:</strong>
    <p class="fw-bold mb-1" style="white-space:pre-wrap">{{ $order->product_question }}</p>
    <p class="mb-0" style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $order->product_answer ?? 'لم يضف العميل إجابة (اختياري)' }}</p>
</div>
@endif
