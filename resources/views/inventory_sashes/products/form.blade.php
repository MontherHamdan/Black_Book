@extends('inventory_sashes.layout')
@section('page_title', $product->exists ? __('inventory_sashes.edit_product') : __('inventory_sashes.add_product'))
@section('content')
<div class="product-sheet card card-body shadow-sm border-0 mt-3 sash-text-start">
    <h4 class="text-primary mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    @include('inventory_sashes.products.tabs')
    <form id="product-form" method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('inventory-sashes.products.update', $product) : route('inventory-sashes.products.store') }}">
        @csrf
        @if($product->exists) @method('PUT') @endif
        <div class="tab-content">
        <section class="tab-pane active" id="details" role="tabpanel" aria-labelledby="tab-details">
        <label class="form-label fw-bold" for="product-name">{{ __('inventory_sashes.product_name') }}</label>
        <input id="product-name" class="form-control mb-3" name="name" maxlength="150" required value="{{ old('name', $product->name) }}">
        <div class="mb-3 p-3 border rounded" data-image-field>
            <label class="form-label fw-bold" for="product-main-image">{{ __('inventory_sashes.main_image') }}</label>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <img id="main-image-preview" class="rounded border" width="96" height="96" style="object-fit:cover"
                     @if($product->main_image_path) src="{{ route('inventory-sashes.products.mainImage', $product) }}" @else hidden @endif
                     alt="{{ __('inventory_sashes.main_image_preview') }}">
                <div class="flex-grow-1">
                    <input type="file" id="product-main-image" class="form-control" name="main_image" accept="image/jpeg,image/png,image/webp" aria-describedby="main-image-help">
                    <div class="form-text" id="main-image-help">{{ __('inventory_sashes.main_image_help', ['size' => min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}</div>
                    @error('main_image')<div class="text-danger">{{ __('inventory_sashes.main_image_error') }}</div>@enderror
                    @if($product->main_image_path)
                        <label class="form-check-label mt-2">
                            <input type="checkbox" class="form-check-input" id="remove-main-image" name="remove_main_image" value="1" @checked(old('remove_main_image'))>
                            {{ __('inventory_sashes.remove_main_image') }}
                        </label>
                    @endif
                </div>
            </div>
        </div>
        @include('inventory_sashes.products.colors')
        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label fw-bold" for="product-type">{{ __('inventory_sashes.product_type') }}</label>
                <select id="product-type" name="product_type" class="form-select" required>
                    <option value="">{{ __('inventory_sashes.choose_product_type') }}</option>
                    @foreach(\App\Models\InventorySashes\Product::TYPES as $type)
                        <option value="{{ $type }}" @selected(old('product_type', $product->product_type) === $type)>{{ __('inventory_sashes.type_'.$type) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold" for="product-category">{{ __('inventory_sashes.category_product') }}</label>
                <select id="product-category" name="category_id" class="form-select" data-search-select="{{ __('inventory_sashes.search_categories') }}" required>
                    <option value="">{{ __('inventory_sashes.choose_category') }}</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <label class="form-label fw-bold" for="product-price">{{ __('inventory_sashes.price_field') }}</label>
        <input id="product-price" class="form-control mb-3" type="number" name="price" min="0" max="99999999.99" step="0.01" value="{{ old('price', $product->price) }}">
        <div class="row align-items-end g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label fw-bold" for="order-display">{{ __('inventory_sashes.display_order') }}</label>
                <input class="form-control" id="order-display" type="number" name="order_display" min="1" max="{{ $lastPosition }}" step="1" placeholder="{{ $lastPosition }}" value="{{ old('order_display', $product->order_display) }}" aria-describedby="order-display-help">
                <div class="form-text" id="order-display-help">{{ __('inventory_sashes.position_help', ['last' => $lastPosition]) }}</div>
            </div>
            <div class="col-md-6">
                <input type="hidden" name="is_active" value="0">
                <label class="form-check-label py-2" for="product-active">
                    <input type="checkbox" class="form-check-input" id="product-active" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
                    {{ __('inventory_sashes.product_active') }}
                </label>
            </div>
        </div>
        <label class="form-label fw-bold" for="description">{{ __('inventory_sashes.description') }}</label>
        <textarea id="description" class="form-control mb-4" rows="4" name="description" maxlength="10000">{{ old('description', $product->description) }}</textarea>
        @include('inventory_sashes.products.questions')
        @include('inventory_sashes.products.detailed-questions')
        </section>
        <section class="tab-pane" id="gallery" role="tabpanel" aria-labelledby="tab-gallery">
            @include('inventory_sashes.products.carousel', ['editing' => true])
            <label class="form-label fw-bold" for="product-files">{{ __('inventory_sashes.add_gallery_media') }}</label>
            <input id="product-files" type="file" class="form-control" name="files[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm">
            <small class="text-muted">{{ __('inventory_sashes.gallery_upload_help', ['size' => min(50, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576)]) }}</small>
            @if($errors->any())<p class="small mb-0">{{ __('inventory_sashes.reselect_files') }}</p>@endif
        </section>
        <section class="tab-pane" id="reviews" role="tabpanel" aria-labelledby="tab-reviews">
            @include('inventory_sashes.products.reviews', ['manageReviews' => false])
        </section>
        <section class="tab-pane" id="stages" role="tabpanel" aria-labelledby="tab-stages">
            @include('inventory_sashes.products.recipe')
        </section>
        </div>
        <div class="border-top mt-4 pt-3">
        <button class="btn btn-success px-4">{{ __('inventory_sashes.save_product') }}</button>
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
        const remove = field.querySelector('input[type="checkbox"]');
        const saved = preview.getAttribute('src');
        let selectedUrl;
        function updatePreview() {
            if (selectedUrl) URL.revokeObjectURL(selectedUrl);
            selectedUrl = input.files[0] ? URL.createObjectURL(input.files[0]) : null;
            const src = selectedUrl || saved;
            preview.hidden = !src || Boolean(remove?.checked);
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
        let nextIndex = rows.children.length;
        add.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace('__index__', nextIndex);
            });
            nextIndex++;
            rows.append(row);
            row.querySelectorAll('[data-image-field]').forEach(initImageField);
            row.querySelector('[data-question-prompt]').focus();
        });
        rows.addEventListener('click', event => {
            const button = event.target.closest('[data-remove-question]');
            if (!button) return;
            button.closest('[data-question-row]').remove();
            add.focus();
        });
    });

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
        colorHelp.hidden = false;
        initColorImages(row);
        row.querySelector('input[type="text"]').focus();
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-color]');
        if (!button) return;
        button.closest('.product-color-row').remove();
        colorHelp.hidden = rows.children.length === 0;
    });
})();
</script>
@endpush
