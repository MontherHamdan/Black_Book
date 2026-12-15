<div class="d-flex align-items-end gap-2 mt-2" data-question-row>
    @if(is_scalar($question['id'] ?? null))
        <input type="hidden" name="questions[{{ $index }}][id]" value="{{ $question['id'] }}">
    @endif
    <label class="flex-grow-1">
        <span class="form-label fw-bold d-block">{{ __('inventory_sashes.question_text') }}</span>
        <input class="form-control" type="text" name="questions[{{ $index }}][prompt]"
            value="{{ is_string($question['prompt'] ?? null) ? $question['prompt'] : '' }}"
            maxlength="{{ \App\Models\InventorySashes\ProductQuestion::MAX_LENGTH }}" data-question-prompt required>
    </label>
    <button type="button" class="btn btn-outline-danger" data-remove-question aria-label="{{ __('inventory_sashes.remove_question') }}">
        <i class="mdi mdi-trash-can-outline" aria-hidden="true"></i>
    </button>
</div>
