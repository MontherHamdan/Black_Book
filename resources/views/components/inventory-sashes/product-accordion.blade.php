@props(['headingId', 'title', 'icon', 'count', 'expanded' => false])

<details {{ $attributes->class('product-editor-accordion') }} aria-labelledby="{{ $headingId }}" @if($expanded) open @endif>
    <summary class="product-editor-summary">
        <i class="mdi mdi-{{ $icon }} product-editor-section-icon" aria-hidden="true"></i>
        <span class="product-editor-summary-title" id="{{ $headingId }}">{{ $title }}</span>
        <span class="product-editor-count" data-item-count>{{ $count }}</span>
        <i class="mdi mdi-chevron-down product-editor-chevron" aria-hidden="true"></i>
    </summary>
    <div class="product-editor-accordion-body">{{ $slot }}</div>
</details>
