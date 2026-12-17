<label>موقع القطع بعد الإنجاز
<select name="location_id" required>
    <option value="">اختر الستاند أو الرف</option>
    @foreach($places as $dest)
        @continue(($dest->order_id && $dest->order_id !== $orderId) || (!$orderId && $dest->kind !== 'plain'))
        <option value="{{ $dest->id }}">{{ $dest->stand }} {{ $dest->shelf }} {{ $dest->order_id ? '· مخصص لهذا الطلب' : '' }}</option>
    @endforeach
</select>
</label>
