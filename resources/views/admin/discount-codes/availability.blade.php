<fieldset class="row mb-4">
    <legend class="h6 fw-bold">توفر كود الخصم</legend>
    <div class="col-md-4 mb-3">
        <label for="is_active" class="form-label">حالة الكود</label>
        <select name="is_active" id="is_active" class="form-select" required>
            <option value="1" @selected((string) old('is_active', (int) ($discountCode->is_active ?? true)) === '1')>فعّال</option>
            <option value="0" @selected((string) old('is_active', (int) ($discountCode->is_active ?? true)) === '0')>غير فعّال</option>
        </select>
    </div>
    <div class="col-md-4 mb-3">
        <label for="starts_on" class="form-label">تاريخ البدء</label>
        <input type="date" name="starts_on" id="starts_on" class="form-control"
            value="{{ old('starts_on', ($discountCode ?? null)?->starts_on?->toDateString()) }}">
    </div>
    <div class="col-md-4 mb-3">
        <label for="ends_on" class="form-label">تاريخ الانتهاء</label>
        <input type="date" name="ends_on" id="ends_on" class="form-control"
            value="{{ old('ends_on', ($discountCode ?? null)?->ends_on?->toDateString()) }}">
    </div>
    <p class="col-12 form-text mb-0">التواريخ اختيارية. الكود الفعّال متاح من بداية يوم البدء حتى نهاية يوم الانتهاء بتوقيت عمّان.</p>
</fieldset>
