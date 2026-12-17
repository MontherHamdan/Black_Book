<input type="hidden" name="unit_id" value="{{ $unit->id }}">
<input type="hidden" name="batch_id" value="{{ $unit->batch_id }}">
<input type="hidden" name="stage_id" value="{{ $unit->stage_id }}">
<label class="short">الكمية<input required type="number" min="1" max="{{ $pile->count() }}" value="{{ $pile->count() }}" name="quantity"></label>
