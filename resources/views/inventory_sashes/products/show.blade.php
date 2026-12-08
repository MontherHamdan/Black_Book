@extends('inventory_sashes.layout')
@section('page_title', $product->name)
@section('content')
<div dir="rtl" class="product-sheet product-overview card card-body mt-3 text-end">
    <header class="product-heading">
        <div class="product-heading-copy">
            <a class="product-back" href="{{ route('inventory-sashes.products.index') }}"><i class="mdi mdi-arrow-right"></i> منتجات التخرج</a>
            <h2>{{ $product->name }}</h2>
            <span class="product-category"><i class="mdi mdi-tag-outline" aria-hidden="true"></i> {{ $product->category->name }}</span>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('inventory-sashes.products.updateMainImage', $product) }}">
            @csrf @method('PUT')
            <input class="visually-hidden" id="heading-main-image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp" required>
            <label class="heading-image-picker" for="heading-main-image">
                @if($product->main_image_path)
                    <img src="{{ route('inventory-sashes.products.mainImage', $product) }}" alt="">
                    <span>تغيير الصورة</span>
                @else
                    <i class="mdi mdi-camera-plus-outline" aria-hidden="true"></i>
                    <span>إضافة الصورة الرئيسية</span>
                @endif
            </label>
            <noscript><button class="btn btn-light" type="submit">حفظ الصورة</button></noscript>
        </form>
    </header>
    @include('inventory_sashes.validation')
    @include('inventory_sashes.products.tabs')
    <div class="tab-content">
        <section id="details" role="tabpanel" aria-labelledby="tab-details" class="tab-pane active">
            <div class="details-heading">
                <h3>معلومات المنتج</h3>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('inventory-sashes.products.edit', $product) }}">
                    <i class="mdi mdi-pencil-outline" aria-hidden="true"></i> تعديل المنتج
                </a>
            </div>
            <div class="product-facts">
                <div class="product-fact product-fact-price">
                    <div class="fact-label"><i class="mdi mdi-tag-outline" aria-hidden="true"></i> سعر المنتج</div>
                    <strong class="fact-value">{{ $product->price === null ? 'غير محدد' : $product->price.' د.أ' }}</strong>
                </div>
                <div class="product-fact">
                    <div class="fact-label"><i class="mdi mdi-sort-numeric-ascending" aria-hidden="true"></i> ترتيب الظهور</div>
                    <strong class="fact-value">{{ $product->order_display ?? 'آخر القائمة' }}</strong>
                </div>
                <div class="product-fact">
                    <div class="fact-label"><i class="mdi mdi-toggle-switch-outline" aria-hidden="true"></i> حالة المنتج</div>
                    <form class="product-status" method="POST" action="{{ route('inventory-sashes.products.status', $product) }}" aria-label="تغيير حالة المنتج">
                        @csrf @method('PATCH')
                        @foreach([1 => 'فعّال', 0 => 'غير فعّال'] as $value => $label)
                            <button type="submit" name="is_active" value="{{ $value }}"
                                aria-pressed="{{ (int) $product->is_active === $value ? 'true' : 'false' }}">
                                @if((int) $product->is_active === $value)<i class="mdi mdi-check" aria-hidden="true"></i>@endif
                                {{ $label }}
                            </button>
                        @endforeach
                    </form>
                </div>
            </div>
            <div class="product-notes">
            <section class="product-description">
                <h3>وصف المنتج</h3>
                <p>{{ $product->description ?: 'لا يوجد وصف.' }}</p>
            </section>
            <section class="product-stats" aria-labelledby="stats-title">
                <div class="stats-heading">
                    <h3 id="stats-title">إحصائيات سريعة</h3>
                    <span>بيانات تجريبية</span>
                </div>
                <dl class="stats-values">
                    <div><dt><i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i> مرّات طلب المنتج</dt><dd>24</dd></div>
                    <div><dt><i class="mdi mdi-package-variant-closed" aria-hidden="true"></i> القطع المطلوبة</dt><dd>36</dd></div>
                    <div><dt><i class="mdi mdi-account-multiple-outline" aria-hidden="true"></i> العملاء الذين طلبوه</dt><dd>18</dd></div>
                </dl>
            </section>
            </div>
        </section>
        <section id="gallery" role="tabpanel" aria-labelledby="tab-gallery" class="tab-pane">
            @include('inventory_sashes.products.gallery')
        </section>
        <section id="reviews" role="tabpanel" aria-labelledby="tab-reviews" class="tab-pane">
            @include('inventory_sashes.products.reviews', ['manageReviews' => true])
        </section>
        <section id="stages" role="tabpanel" aria-labelledby="tab-stages" class="tab-pane">
            <form id="product-form" method="post" action="{{ route('inventory-sashes.products.updateStages', $product) }}">
                @csrf @method('PUT')
                @include('inventory_sashes.products.recipe', ['stagesOnly' => true])
                <button class="btn btn-success">حفظ المراحل</button>
            </form>
        </section>
    </div>
</div>
@endsection
@push('scripts')
<script>
    document.getElementById('heading-main-image').addEventListener('change', function () {
        if (this.files.length) this.form.requestSubmit();
    });
</script>
@endpush
