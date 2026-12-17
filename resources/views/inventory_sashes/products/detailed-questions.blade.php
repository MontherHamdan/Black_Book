@php
    $savedQuestions = $product->detailedQuestions->keyBy('id');
    $questions = old('detailed_questions', $product->detailedQuestions->map->only(['id', 'prompt', 'answer_type', 'is_required', 'is_placement', 'suggestions', 'show_when_value_id'])->all());
    $questions = is_array($questions) ? array_values($questions) : [];
@endphp
<x-inventory-sashes.product-accordion heading-id="detailed-questions-heading" :title="__('inventory_sashes.detailed_questions')"
    icon="text-box-check-outline" :count="count($questions)" :expanded="$errors->hasAny(['detailed_questions', 'detailed_questions.*'])" data-question-editor>
    <input type="hidden" name="detailed_questions_present" value="1">
    <div class="product-editor-accordion-toolbar">
        <p class="form-text m-0">{{ __('inventory_sashes.detailed_questions_help') }}</p>
        <button type="button" class="btn product-editor-add" data-add-question>
            <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_question') }}
        </button>
    </div>
    <div class="d-grid gap-3" data-question-rows>
        @foreach($questions as $index => $question)
            @include('inventory_sashes.products.detailed-question-row', ['question' => (array) $question])
        @endforeach
    </div>
    <template>
        @include('inventory_sashes.products.detailed-question-row', ['index' => '__index__', 'question' => []])
    </template>
</x-inventory-sashes.product-accordion>
