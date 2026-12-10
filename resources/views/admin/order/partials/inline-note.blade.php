<form action="{{ $action }}" method="POST" dir="rtl" data-order-note-editor>
    @csrf
    @method('PATCH')
    <input type="hidden" name="version" value="{{ $version }}">
    <div class="d-flex align-items-start gap-2">
        <textarea name="{{ $field }}" class="form-control note-box auto-dir" dir="auto"
            rows="{{ max(2, substr_count((string) $value, "\n") + 1) }}" style="field-sizing: content; min-height: 70px;"
            aria-label="{{ $label }}" placeholder="لا توجد ملاحظات حتى الآن."
            @if(isset($limit)) maxlength="{{ $limit }}" @endif>{{ $value }}</textarea>
        <button class="btn btn-primary btn-sm flex-shrink-0" type="submit" hidden>حفظ</button>
    </div>
    <p class="small mt-1 mb-0" role="status" hidden></p>
</form>
