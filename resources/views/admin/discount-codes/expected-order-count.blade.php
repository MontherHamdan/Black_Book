<div class="col-md-6 mb-3 group-fields" style="display: none;">
    <label class="form-label fw-bold" for="expected_order_count">العدد المتوقع للطلبات <span class="text-muted">(اختياري)</span></label>
    <input type="number" name="expected_order_count" id="expected_order_count" class="form-control shadow-sm"
        min="1" max="1000000" step="1" inputmode="numeric"
        value="{{ old('expected_order_count', $expectedOrderCount ?? null) }}">
</div>
