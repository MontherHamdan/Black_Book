@extends('inventory_sashes.layout')
@section('page_title', $product->exists ? 'تعديل المنتج' : 'إضافة منتج')
@section('content')
<div dir="rtl" class="product-sheet card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="text-primary mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    @include('inventory_sashes.products.tabs')
    <form id="product-form" method="POST" enctype="multipart/form-data" action="{{ $product->exists ? route('inventory-sashes.products.update', $product) : route('inventory-sashes.products.store') }}">
        @csrf
        @if($product->exists) @method('PUT') @endif
        <div class="tab-content">
        <section class="tab-pane active" id="details" role="tabpanel" aria-labelledby="tab-details">
        <label class="form-label fw-bold" for="product-name">اسم المنتج</label>
        <input id="product-name" class="form-control mb-3" name="name" maxlength="150" required value="{{ old('name', $product->name) }}">
        <div class="mb-3 p-3 border rounded">
            <label class="form-label fw-bold" for="product-main-image">الصورة الرئيسية</label>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <img id="main-image-preview" class="rounded border" width="96" height="96" style="object-fit:cover"
                     @if($product->main_image_path) src="{{ route('inventory-sashes.products.mainImage', $product) }}" @else hidden @endif
                     alt="معاينة الصورة الرئيسية">
                <div class="flex-grow-1">
                    <input type="file" id="product-main-image" class="form-control" name="main_image" accept="image/jpeg,image/png,image/webp" aria-describedby="main-image-help">
                    <div class="form-text" id="main-image-help">تظهر في قائمة المنتجات وصفحة التفاصيل. JPG أو PNG أو WebP حتى {{ min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576) }} ميغابايت.</div>
                    @error('main_image')<div class="text-danger">اختر صورة بالصيغة والحجم المحددين.</div>@enderror
                    @if($product->main_image_path)
                        <label class="form-check-label mt-2">
                            <input type="checkbox" class="form-check-input" id="remove-main-image" name="remove_main_image" value="1" @checked(old('remove_main_image'))>
                            إزالة الصورة الرئيسية
                        </label>
                    @endif
                </div>
            </div>
        </div>
        <div class="mb-3">
            <label class="form-label fw-bold" for="product-category">تصنيف المنتج</label>
            <select id="product-category" name="category_id" class="form-select" data-search-select="ابحث عن تصنيف" required>
                <option value="">اختر التصنيف</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <label class="form-label fw-bold" for="product-price">السعر (د.أ)</label>
        <input id="product-price" class="form-control mb-3" type="number" name="price" min="0" max="99999999.99" step="0.01" value="{{ old('price', $product->price) }}">
        <div class="row align-items-end g-3 mb-3">
            <div class="col-md-6">
                <label class="form-label fw-bold" for="order-display">ترتيب الظهور</label>
                <input class="form-control" id="order-display" type="number" name="order_display" min="1" max="4294967295" step="1" placeholder="آخر القائمة" value="{{ old('order_display', $product->order_display) }}">
            </div>
            <div class="col-md-6">
                <input type="hidden" name="is_active" value="0">
                <label class="form-check-label py-2" for="product-active">
                    <input type="checkbox" class="form-check-input" id="product-active" name="is_active" value="1" @checked(old('is_active', $product->is_active))>
                    المنتج فعّال
                </label>
            </div>
        </div>
        <label class="form-label fw-bold" for="description">الوصف</label>
        <textarea id="description" class="form-control mb-4" rows="4" name="description" maxlength="10000">{{ old('description', $product->description) }}</textarea>
        </section>
        <section class="tab-pane" id="gallery" role="tabpanel" aria-labelledby="tab-gallery">
            @include('inventory_sashes.products.carousel', ['editing' => true])
            <label class="form-label fw-bold" for="product-files">إضافة صور أو فيديوهات</label>
            <input id="product-files" type="file" class="form-control" name="files[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm">
            <small class="text-muted">حتى 12 ملفًا في المرة الواحدة، وبحد أقصى {{ min(50, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576) }} ميغابايت للملف.</small>
            @if($errors->any())<p class="small mb-0">إذا اخترت ملفات قبل محاولة الحفظ السابقة، اخترها مجددًا.</p>@endif
        </section>
        <section class="tab-pane" id="reviews" role="tabpanel" aria-labelledby="tab-reviews">
            @include('inventory_sashes.products.reviews', ['manageReviews' => false])
        </section>
        <section class="tab-pane" id="stages" role="tabpanel" aria-labelledby="tab-stages">
            @include('inventory_sashes.products.recipe')
        </section>
        </div>
        <div class="border-top mt-4 pt-3">
        <button class="btn btn-success px-4">حفظ المنتج</button>
        <a class="btn btn-light" href="{{ route('inventory-sashes.products.index') }}">رجوع</a>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const input = document.getElementById('product-main-image');
    const preview = document.getElementById('main-image-preview');
    const remove = document.getElementById('remove-main-image');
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
})();
</script>
@endpush
