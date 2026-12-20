<input type="hidden" name="unit_id" value="{{ $unit->id }}">
<input type="hidden" name="batch_id" value="{{ $unit->batch_id }}">
<input type="hidden" name="stage_id" value="{{ $unit->stage_id }}">
@if(!empty($singlePiece))
    <input type="hidden" name="quantity" value="1">
@else
    <label class="short">الكمية<input required type="number" inputmode="numeric" min="1" max="{{ $pile->count() }}" value="{{ $pile->count() }}" name="quantity"></label>
@endif
