@extends('inventory_sashes.layout')
@section('page_title', $product->exists ? __('inventory_sashes.edit_product') : __('inventory_sashes.add_product'))
@push('styles')
<link rel="stylesheet" href="{{ asset('css/sash-product-editor.css') }}?v={{ filemtime(public_path('css/sash-product-editor.css')) }}">
@endpush
@section('content')
<div class="product-editor sash-text-start">
    <header class="product-editor-header">
        <a class="product-editor-back" href="{{ route('inventory-sashes.products.index') }}">
            <i class="mdi mdi-arrow-{{ app()->isLocale('ar') ? 'right' : 'left' }}" aria-hidden="true"></i>
            {{ __('inventory_sashes.products') }}
        </a>
        <h1>@yield('page_title')</h1>
    </header>

    @include('inventory_sashes.validation')
    @include('inventory_sashes.products.tabs')
    <form id="product-form" method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('inventory-sashes.products.update', $product) : route('inventory-sashes.products.store') }}">
        @csrf
        @if($product->exists) @method('PUT') @endif
        <div class="tab-content">
            <section class="tab-pane active" id="details" role="tabpanel" aria-labelledby="tab-details">
                <div class="product-editor-stack">
                    <section class="product-editor-card" aria-labelledby="main-image-heading" data-image-field>
                        <h2 id="main-image-heading"><label for="product-main-image">{{ __('inventory_sashes.main_image') }}</label></h2>
                        <div class="product-editor-image-preview">
                            <img id="main-image-preview" alt="{{ __('inventory_sashes.main_image_preview') }}"
                                @if($product->main_image_path) src="{{ route('inventory-sashes.products.mainImage', $product) }}" @else hidden @endif>
                            <div class="product-editor-image-empty" data-image-placeholder @if($product->main_image_path) hidden @endif>
                                <i class="mdi mdi-image-outline" aria-hidden="true"></i>
                                <span>{{ __('inventory_sashes.no_image') }}</span>
                            </div>
                        </div>
                        <div class="product-editor-image-settings">
                            <div>
                                <input type="file" id="product-main-image" class="form-control" name="main_image" accept="image/jpeg,image/png,image/webp" aria-describedby="main-image-help">
                                <p class="form-text mb-0" id="main-image-help">{{ __('inventory_sashes.main_image_help', ['size' => min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}</p>
                                @error('main_image')<div class="text-danger">{{ __('inventory_sashes.main_image_error') }}</div>@enderror
                            </div>
                            @if($product->main_image_path)
                                <label class="product-editor-check text-danger">
                                    <input type="checkbox" class="form-check-input" id="remove-main-image" name="remove_main_image" value="1" @checked(old('remove_main_image'))>
                                    {{ __('inventory_sashes.remove_main_image') }}
                                </label>
                            @endif
                        </div>
                    </section>

                    <section class="product-editor-card" aria-labelledby="product-info-heading">
                        <div class="product-editor-card-heading">
                            <h2 class="mb-0" id="product-info-heading">{{ __('inventory_sashes.product_info') }}</h2>
                            <a class="btn product-editor-add" href="#stages">
                                <i class="mdi mdi-format-list-numbered" aria-hidden="true"></i>
                                {{ __('inventory_sashes.stages') }}
                            </a>
                        </div>
                        <div class="product-editor-fields">
                            <div>
                                <label class="form-label fw-bold" for="product-type">{{ __('inventory_sashes.product_type') }}</label>
                                <select id="product-type" name="product_type" class="form-select" required>
                                    <option value="">{{ __('inventory_sashes.choose_product_type') }}</option>
                                    @foreach(\App\Models\InventorySashes\Product::TYPES as $type)
                                        <option value="{{ $type }}" @selected(old('product_type', $product->product_type) === $type)>{{ __('inventory_sashes.type_'.$type) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="form-label fw-bold" for="product-category">{{ __('inventory_sashes.category_product') }}</label>
                                <select id="product-category" name="category_id" class="form-select" data-search-select="{{ __('inventory_sashes.search_categories') }}" required>
                                    <option value="">{{ __('inventory_sashes.choose_category') }}</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="product-editor-name">
                                <div>
                                    <label class="form-label fw-bold" for="product-name">{{ __('inventory_sashes.product_name') }}</label>
                                    <input id="product-name" class="form-control" name="name" maxlength="150" required value="{{ old('name', $product->name) }}">
                                </div>
                                <input type="hidden" name="is_active" value="0">
                                <label class="product-editor-check" for="product-active">
                                    <input type="checkbox" class="form-check-input" id="product-active" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
                                    {{ __('inventory_sashes.product_active') }}
                                </label>
                            </div>
                            <div>
                                <label class="form-label fw-bold" for="product-price">{{ __('inventory_sashes.price_field') }}</label>
                                <input id="product-price" class="form-control" type="number" name="price" min="0" max="99999999.99" step="0.01" value="{{ old('price', $product->price) }}">
                            </div>
                            <div>
                                <label class="form-label fw-bold" for="order-display">{{ __('inventory_sashes.display_order') }}</label>
                                <input class="form-control" id="order-display" type="number" name="order_display" min="1" max="{{ $lastPosition }}" step="1" placeholder="{{ $lastPosition }}" value="{{ old('order_display', $product->order_display) }}" aria-describedby="order-display-help">
                                <div class="form-text" id="order-display-help">{{ __('inventory_sashes.position_help', ['last' => $lastPosition]) }}</div>
                            </div>
                            <div class="product-editor-description">
                                <label class="form-label fw-bold" for="description">{{ __('inventory_sashes.description') }}</label>
                                <textarea id="description" class="form-control" rows="5" name="description" maxlength="10000">{{ old('description', $product->description) }}</textarea>
                            </div>
                        </div>
                    </section>

                    @include('inventory_sashes.products.colors')
                    @include('inventory_sashes.products.options')
                    @include('inventory_sashes.products.questions')
                    @include('inventory_sashes.products.detailed-questions')
                </div>
            </section>
            <section class="tab-pane product-editor-card" id="gallery" role="tabpanel" aria-labelledby="tab-gallery">
                @include('inventory_sashes.products.carousel', ['editing' => true])
                <label class="form-label fw-bold" for="product-files">{{ __('inventory_sashes.add_gallery_media') }}</label>
                <input id="product-files" type="file" class="form-control" name="files[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm">
                <small class="text-muted">{{ __('inventory_sashes.gallery_upload_help', ['size' => min(50, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}</small>
                @if($errors->any())<p class="small mb-0">{{ __('inventory_sashes.reselect_files') }}</p>@endif
            </section>
            <section class="tab-pane product-editor-card" id="reviews" role="tabpanel" aria-labelledby="tab-reviews">
                @include('inventory_sashes.products.reviews', ['manageReviews' => false])
            </section>
            <section class="tab-pane product-editor-card" id="stages" role="tabpanel" aria-labelledby="tab-stages">
                @include('inventory_sashes.products.recipe')
            </section>
        </div>
        <div class="product-editor-actions">
            <button class="btn btn-success" type="submit">{{ __('inventory_sashes.save_product') }}</button>
            <a class="btn btn-light" href="{{ route('inventory-sashes.products.index') }}">{{ __('inventory_sashes.back') }}</a>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
(() => {
    function initImageField(field) {
        const input = field.querySelector('input[type="file"]');
        const preview = field.querySelector('img');
        const placeholder = field.querySelector('[data-image-placeholder]');
        const remove = field.querySelector('input[type="checkbox"]');
        const saved = preview.getAttribute('src');
        let selectedUrl;
        function updatePreview() {
            if (selectedUrl) URL.revokeObjectURL(selectedUrl);
            selectedUrl = input.files[0] ? URL.createObjectURL(input.files[0]) : null;
            const src = selectedUrl || saved;
            preview.hidden = !src || Boolean(remove?.checked);
            if (placeholder) placeholder.hidden = !preview.hidden;
            if (src) preview.src = src;
            else preview.removeAttribute('src');
        }
        input.addEventListener('change', () => {
            if (remove && input.files.length) remove.checked = false;
            updatePreview();
        });
        remove?.addEventListener('change', () => {
            if (remove.checked) input.value = '';
            updatePreview();
        });
        updatePreview();
    }

    document.querySelectorAll('[data-image-field]').forEach(initImageField);
    document.querySelectorAll('[data-question-editor]').forEach(section => {
        const rows = section.querySelector('[data-question-rows]');
        const template = section.querySelector('template');
        const add = section.querySelector('[data-add-question]');
        const count = section.querySelector('[data-item-count]');
        let nextIndex = rows.children.length;
        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace('__index__', nextIndex);
            });
            nextIndex++;
            rows.append(row);
            count.textContent = rows.children.length;
            row.querySelectorAll('[data-image-field]').forEach(initImageField);
            updateQuestionOptions();
            row.querySelector('[data-question-prompt]').focus();
        });
        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-remove-question]');
            if (!button) return;
            button.closest('[data-question-row]').remove();
            count.textContent = rows.children.length;
            add.focus();
        });
    });

    @include('inventory_sashes.products.option-editor-script')

    function initColorImages(row) {
        const uploads = row.querySelector('input[type="file"]');
        const primary = row.querySelector('[data-primary-image]');
        const removeBoxes = row.querySelectorAll('[data-remove-image]');
        function updateChoices() {
            const selected = primary.value;
            primary.querySelectorAll('[data-new-image]').forEach(option => option.remove());
            Array.from(uploads.files).forEach((file, index) => {
                const option = new Option(file.name, 'new:' + index);
                option.dataset.newImage = '';
                primary.add(option);
            });
            removeBoxes.forEach(box => {
                const option = Array.from(primary.options).find(option => option.value === box.value);
                option.disabled = box.checked;
            });
            const choice = Array.from(primary.options).find(option => option.value === selected && !option.disabled);
            primary.value = choice ? selected : '';
        }
        uploads.addEventListener('change', () => {
            if (primary.value.startsWith('new:')) primary.value = '';
            updateChoices();
        });
        removeBoxes.forEach(box => box.addEventListener('change', updateChoices));
        updateChoices();
    }

    const rows = document.getElementById('color-rows');
    const colorHelp = document.getElementById('color-help');
    const colorCount = rows.closest('details').querySelector('[data-item-count]');
    const template = document.getElementById('color-template');
    let nextIndex = rows.children.length;
    Array.from(rows.children).forEach(initColorImages);
    document.getElementById('add-color').addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach(input => {
            input.name = input.name.replace('__index__', nextIndex);
        });
        nextIndex++;
        rows.append(row);
        colorCount.textContent = rows.children.length;
        colorHelp.hidden = false;
        initColorImages(row);
        row.querySelector('input[type="text"]').focus();
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-color]');
        if (!button) return;
        button.closest('.product-color-row').remove();
        colorCount.textContent = rows.children.length;
        colorHelp.hidden = rows.children.length === 0;
    });
})();
</script>
@endpush
