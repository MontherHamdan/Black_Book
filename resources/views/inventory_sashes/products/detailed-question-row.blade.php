@php
    $saved = $savedQuestions->get(is_scalar($question['id'] ?? null) ? (int) $question['id'] : 0);
    $prefix = 'detailed_questions['.$index.']';
@endphp
<div class="border rounded p-3 mt-3" data-question-row>
    @if($saved)
        <input type="hidden" name="{{ $prefix }}[id]" value="{{ $saved->id }}">
    @endif
    <div class="d-flex align-items-end gap-2">
        <label class="flex-grow-1">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.question_text') }}</span>
            <input class="form-control" type="text" name="{{ $prefix }}[prompt]"
                value="{{ is_string($question['prompt'] ?? null) ? $question['prompt'] : '' }}"
                maxlength="{{ \App\Models\InventorySashes\ProductQuestion::MAX_LENGTH }}" data-question-prompt required>
        </label>
        <button type="button" class="btn btn-outline-danger" data-remove-question aria-label="{{ __('inventory_sashes.remove_question') }}">
            <i class="mdi mdi-trash-can-outline" aria-hidden="true"></i>
        </button>
    </div>
    <div class="row g-2 mt-2">
        <label class="col-sm-6">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.answer_type') }}</span>
            <select class="form-select" data-answer-type name="{{ $prefix }}[answer_type]">
                @foreach(\App\Models\InventorySashes\ProductDetailedQuestion::ANSWER_TYPES as $type)
                    <option value="{{ $type }}" @selected(($question['answer_type'] ?? 'text') === $type)>{{ __('inventory_sashes.answer_'.$type) }}</option>
                @endforeach
            </select>
        </label>
        <label class="col-sm-6">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.answer_requirement') }}</span>
            <select class="form-select" name="{{ $prefix }}[is_required]">
                <option value="0" @selected(empty($question['is_required']))>{{ __('inventory_sashes.answer_optional') }}</option>
                <option value="1" @selected(!empty($question['is_required']))>{{ __('inventory_sashes.answer_required') }}</option>
            </select>
        </label>
    </div>
    <fieldset class="row g-2 mt-1" data-wear-fields>
        <label class="col-md-6">
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.show_when') }}</span>
            <select class="form-select" name="{{ $prefix }}[show_when]" data-condition
                data-ref="{{ $question['show_when'] ?? (isset($question['show_when_value_id']) ? 'id-'.$question['show_when_value_id'] : '') }}">
                <option value="">{{ __('inventory_sashes.always') }}</option>
            </select>
        </label>
        <label class="col-md-6" data-suggestions>
            <span class="form-label fw-bold d-block">{{ __('inventory_sashes.suggestions') }}</span>
            <textarea class="form-control" rows="2" maxlength="2000" name="{{ $prefix }}[suggestions]">{{ $question['suggestions'] ?? '' }}</textarea>
        </label>
        <label class="col-12 product-editor-check" data-placement>
            <input type="hidden" name="{{ $prefix }}[is_placement]" value="0">
            <input type="checkbox" class="form-check-input" name="{{ $prefix }}[is_placement]" value="1" @checked(!empty($question['is_placement']))>
            {{ __('inventory_sashes.is_placement') }}
        </label>
    </fieldset>
    <div class="d-flex align-items-center flex-wrap gap-3 mt-3" data-image-field>
        <img class="rounded border" width="72" alt="{{ __('inventory_sashes.question_illustration') }}"
            @if($saved?->illustration_path) src="{{ route('inventory-sashes.products.questionIllustration', [$product, $saved]) }}" @else hidden @endif>
        <div class="flex-grow-1">
            <label class="d-block">
                <span class="form-label fw-bold d-block">{{ __('inventory_sashes.question_illustration') }}</span>
                <input class="form-control" type="file" name="{{ $prefix }}[illustration]" accept="image/jpeg,image/png,image/webp">
            </label>
            @if($saved?->illustration_path)
                <label class="mt-1">
                    <input class="form-check-input" type="checkbox" name="{{ $prefix }}[remove_illustration]" value="1" @checked(!empty($question['remove_illustration']))> {{ __('inventory_sashes.remove_color_image') }}
                </label>
            @endif
        </div>
    </div>
</div>
