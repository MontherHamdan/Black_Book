@php
    $savedQuestions = $product->detailedQuestions->keyBy('id');
    $questions = old('detailed_questions', $product->detailedQuestions->map->only(['id', 'prompt', 'answer_type', 'is_required'])->all());
    $questions = is_array($questions) ? array_values($questions) : [];
@endphp
<section class="border rounded p-3 mb-3" aria-labelledby="detailed-questions-heading" data-question-editor>
    <input type="hidden" name="detailed_questions_present" value="1">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h5 class="m-0" id="detailed-questions-heading">{{ __('inventory_sashes.detailed_questions') }}</h5>
        <button type="button" class="btn btn-sm btn-outline-success" data-add-question>
            <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_question') }}
        </button>
    </div>
    <p class="form-text mb-0">{{ __('inventory_sashes.detailed_questions_help') }}</p>
    <div class="d-grid gap-3" data-question-rows>
        @foreach($questions as $index => $question)
            @include('inventory_sashes.products.detailed-question-row', ['question' => (array) $question])
        @endforeach
    </div>
    <template>
        @include('inventory_sashes.products.detailed-question-row', ['index' => '__index__', 'question' => []])
    </template>
</section>
