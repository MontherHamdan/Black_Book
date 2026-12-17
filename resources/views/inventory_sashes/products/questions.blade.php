@php
    $questions = old('questions', $product->questions->map->only(['id', 'prompt'])->all());
    $questions = is_array($questions) ? array_values($questions) : [];
@endphp
<x-inventory-sashes.product-accordion id="product-questions" heading-id="question-heading" :title="__('inventory_sashes.customer_questions')"
    icon="message-question-outline" :count="count($questions)" :expanded="$errors->hasAny(['questions', 'questions.*'])" data-question-editor>
    <input type="hidden" name="questions_present" value="1">
    <div class="product-editor-accordion-toolbar">
        <p class="form-text m-0">{{ __('inventory_sashes.customer_questions_help') }}</p>
        <button type="button" class="btn product-editor-add" data-add-question>
            <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_question') }}
        </button>
    </div>
    <div class="d-grid gap-2" data-question-rows>
        @foreach($questions as $index => $question)
            @include('inventory_sashes.products.question-row', ['question' => (array) $question])
        @endforeach
    </div>
    <template>
        @include('inventory_sashes.products.question-row', ['index' => '__index__', 'question' => []])
    </template>
</x-inventory-sashes.product-accordion>
