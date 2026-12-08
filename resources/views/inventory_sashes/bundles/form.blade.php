@extends('inventory_sashes.layout')
@section('page_title', $bundle->exists ? 'تعديل البكج' : 'إضافة بكج')
@section('content')
<div dir="rtl" class="card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    <form method="post" enctype="multipart/form-data" action="{{ $bundle->exists ? route('inventory-sashes.bundles.update', $bundle) : route('inventory-sashes.bundles.store') }}">
        @csrf
        @if($bundle->exists) @method('PUT') @endif
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label fw-bold" for="bundle-name">اسم البكج</label>
                        <input class="form-control" id="bundle-name" name="name" maxlength="150" required value="{{ old('name', $bundle->name) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold" for="bundle-price">سعر البكج (د.أ)</label>
                        <input class="form-control" type="number" id="bundle-price" name="price" min="0" max="99999999.99" step="0.01" required value="{{ old('price', $bundle->price) }}">
                    </div>
                </div>
                <label class="form-label fw-bold" for="bundle-products">منتجات البكج</label>
                <select class="form-select" id="bundle-products" name="products[]" multiple required data-search-select="ابحث عن منتج" aria-describedby="bundle-products-help">
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected(in_array($product->id, (array) old('products', $errors->any() ? [] : $selected)))>{{ $product->name }}</option>
                    @endforeach
                </select>
                <div id="bundle-products-help" class="form-text mb-3">اختر منتجين مختلفين على الأقل.</div>
                <label class="form-label fw-bold" for="bundle-description">وصف البكج</label>
                <textarea class="form-control" id="bundle-description" name="description" rows="4" maxlength="10000" required>{{ old('description', $bundle->description) }}</textarea>
            </div>
            <div class="col-lg-4">
                <div class="border rounded p-3">
                    <label class="form-label fw-bold" for="bundle-image">صورة البكج</label>
                    <img id="bundle-preview" class="rounded w-100 mb-3" height="175" style="object-fit:contain"
                         @if($bundle->exists) src="{{ route('inventory-sashes.bundles.image', $bundle) }}" @else hidden @endif alt="معاينة صورة البكج">
                    <input class="form-control" id="bundle-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" @required(!$bundle->exists) aria-describedby="bundle-image-help">
                    <div id="bundle-image-help" class="form-text">JPG أو PNG أو WebP حتى {{ min(5, \Illuminate\Http\UploadedFile::getMaxFilesize() / 1048576) }} ميغابايت.</div>
                </div>
            </div>
        </div>
        <div class="mt-4 pt-3 border-top">
            <button class="btn btn-success px-4" type="submit">حفظ البكج</button>
            <a class="btn btn-light" href="{{ route('inventory-sashes.bundles.index') }}">رجوع</a>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const preview = document.getElementById('bundle-preview');
    const saved = preview.getAttribute('src');
    let selectedUrl;
    document.getElementById('bundle-image').addEventListener('change', function () {
        if (selectedUrl) URL.revokeObjectURL(selectedUrl);
        selectedUrl = this.files.length ? URL.createObjectURL(this.files[0]) : null;
        const src = selectedUrl || saved;
        preview.hidden = !src;
        if (src) preview.src = src;
        else preview.removeAttribute('src');
    });
})();
</script>
@endpush
