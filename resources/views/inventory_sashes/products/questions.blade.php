@php
    $questions = old('questions', $product->questions->map->only(['id', 'prompt'])->all());
    $questions = is_array($questions) ? array_values($questions) : [];
@endphp
<section id="product-questions" class="border rounded p-3 mb-3" aria-labelledby="question-heading">
    <input type="hidden" name="questions_present" value="1">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h5 class="m-0" id="question-heading">{{ __('inventory_sashes.customer_questions') }}</h5>
        <button type="button" class="btn btn-sm btn-outline-success" data-add-question>
            <i class="mdi mdi-plus" aria-hidden="true"></i> {{ __('inventory_sashes.add_question') }}
        </button>
    </div>
    <p class="form-text mb-0">{{ __('inventory_sashes.customer_questions_help') }}</p>
    <div class="d-grid gap-2" data-question-rows>
        @foreach($questions as $index => $question)
            @include('inventory_sashes.products.question-row', ['question' => (array) $question])
        @endforeach
    </div>
    <template>
        @include('inventory_sashes.products.question-row', ['index' => '__index__', 'question' => []])
    </template>
</section>
@push('scripts')
<script>
(() => {
    const section = document.getElementById('product-questions');
    const rows = section.querySelector('[data-question-rows]');
    const addButton = section.querySelector('[data-add-question]');
    const template = section.querySelector('template');
    let nextIndex = rows.children.length;

    addButton.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        const input = row.querySelector('input');
        input.name = input.name.replace('__index__', nextIndex++);
        rows.append(row);
        input.focus();
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-question]');
        if (!button) return;
        button.closest('[data-question-row]').remove();
        addButton.focus();
    });
})();
</script>
@endpush
