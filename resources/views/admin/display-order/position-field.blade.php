@php($previousPosition = old('display_position'))
<div class="col-12 col-md-6" dir="rtl">
    <label for="display-position" class="form-label">
        <i class="fas fa-sort ms-1 text-primary" aria-hidden="true"></i> ترتيب العرض
    </label>
    <input type="number" id="display-position" name="display_position"
        class="form-control form-control-custom @error('display_position') is-invalid @enderror"
        value="{{ is_scalar($previousPosition) ? $previousPosition : $displayPosition }}" min="1" max="{{ $itemCount }}"
        step="1" required aria-describedby="display-position-hint">
    <small id="display-position-hint" class="text-muted mt-2 d-block">
        اختر موقع العرض من 1 إلى {{ $itemCount }}. رقم 1 يظهر أولًا.
    </small>
    @error('display_position')
        <div class="invalid-feedback d-block fw-bold mt-2">{{ $message }}</div>
    @enderror
</div>
