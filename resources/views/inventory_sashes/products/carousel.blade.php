<div class="media-viewer mb-3" data-product-gallery @if($editing) data-preview-input="product-files" @endif role="region" aria-label="معرض المنتج">
    <div class="media-slides">
        @foreach($media as $file)
            <div data-slide @if(!$loop->first) hidden @endif>
                <div class="media-frame">
                    @if(str_starts_with($file->mime_type, 'video/'))
                        <video controls playsinline preload="none" src="{{ route('inventory-sashes.products.file', [$product, $file->id]) }}"></video>
                    @else
                        <img loading="lazy" alt="{{ $product->name }}" src="{{ route('inventory-sashes.products.file', [$product, $file->id]) }}">
                    @endif
                </div>
                <div class="p-2">
                    @if($editing)
                        <label><input type="checkbox" name="remove_files[]" value="{{ $file->id }}" @checked(in_array($file->id, (array) old('remove_files', [])))> إزالة عند الحفظ</label>
                    @else
                        <form method="POST" action="{{ route('inventory-sashes.products.removeFile', [$product, $file->id]) }}" onsubmit="return confirm('حذف الملف من المعرض؟')">
                            @csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">حذف الملف</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <div class="media-empty" @if($media->isNotEmpty()) hidden @endif><i class="mdi mdi-image-multiple-outline"></i> المعرض فارغ</div>
    <div class="media-controls" @if($media->count() < 2) hidden @endif>
        <button type="button" class="btn btn-light" data-prev aria-label="الوسيط السابق">→</button>
        <output aria-live="polite"></output>
        <button type="button" class="btn btn-light" data-next aria-label="الوسيط التالي">←</button>
    </div>
</div>
@once
@push('styles')
<link rel="stylesheet" href="{{ asset('css/sash-product.css') }}?v={{ filemtime(public_path('css/sash-product.css')) }}">
@endpush
@push('scripts')
<script src="{{ asset('assets/js/sash-gallery.js') }}"></script>
@endpush
@endonce
