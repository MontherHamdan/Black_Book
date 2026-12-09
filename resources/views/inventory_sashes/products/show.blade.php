@extends('inventory_sashes.layout')
@section('page_title', $product->name)
@section('content')
<div class="product-sheet product-overview card card-body mt-3 sash-text-start">
    <header class="product-heading">
        <div class="product-heading-copy">
            <a class="product-back" href="{{ route('inventory-sashes.products.index') }}"><i class="mdi {{ app()->isLocale('ar') ? 'mdi-arrow-right' : 'mdi-arrow-left' }}"></i> {{ __('inventory_sashes.graduation_products') }}</a>
            <h2>{{ $product->name }}</h2>
            <span class="product-category"><i class="mdi mdi-tag-outline" aria-hidden="true"></i> {{ $product->category->name }}</span>
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route('inventory-sashes.products.updateMainImage', $product) }}">
            @csrf @method('PUT')
            <input class="visually-hidden" id="heading-main-image" type="file" name="main_image" accept="image/jpeg,image/png,image/webp" required>
            <label class="heading-image-picker" for="heading-main-image">
                @if($product->main_image_path)
                    <img src="{{ route('inventory-sashes.products.mainImage', $product) }}" alt="">
                    <span>{{ __('inventory_sashes.change_image') }}</span>
                @else
                    <i class="mdi mdi-camera-plus-outline" aria-hidden="true"></i>
                    <span>{{ __('inventory_sashes.add_main_image') }}</span>
                @endif
            </label>
            <noscript><button class="btn btn-light" type="submit">{{ __('inventory_sashes.save_image') }}</button></noscript>
        </form>
    </header>
    @include('inventory_sashes.validation')
    @include('inventory_sashes.products.tabs')
    <div class="tab-content">
        <section id="details" role="tabpanel" aria-labelledby="tab-details" class="tab-pane active">
            <div class="details-heading">
                <h3>{{ __('inventory_sashes.product_info') }}</h3>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('inventory-sashes.products.edit', $product) }}">
                    <i class="mdi mdi-pencil-outline" aria-hidden="true"></i> {{ __('inventory_sashes.edit_product') }}
                </a>
            </div>
            <div class="product-facts">
                <div class="product-fact product-fact-price">
                    <div class="fact-label"><i class="mdi mdi-tag-outline" aria-hidden="true"></i> {{ __('inventory_sashes.product_price') }}</div>
                    <strong class="fact-value">{{ $product->price === null ? __('inventory_sashes.not_set') : __('inventory_sashes.price_amount', ['amount' => $product->price]) }}</strong>
                </div>
                <div class="product-fact">
                    <div class="fact-label"><i class="mdi mdi-sort-numeric-ascending" aria-hidden="true"></i> {{ __('inventory_sashes.display_order') }}</div>
                    <strong class="fact-value">{{ $product->order_display ?? __('inventory_sashes.end_of_list') }}</strong>
                </div>
                <div class="product-fact">
                    <div class="fact-label"><i class="mdi mdi-toggle-switch-outline" aria-hidden="true"></i> {{ __('inventory_sashes.product_status') }}</div>
                    <form class="product-status" method="POST" action="{{ route('inventory-sashes.products.status', $product) }}" aria-label="{{ __('inventory_sashes.change_product_status') }}">
                        @csrf @method('PATCH')
                        @foreach([1 => __('inventory_sashes.active'), 0 => __('inventory_sashes.inactive')] as $value => $label)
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
                <h3>{{ __('inventory_sashes.product_description') }}</h3>
                <p>{{ $product->description ?: __('inventory_sashes.no_description') }}</p>
            </section>
            <section class="product-stats" aria-labelledby="stats-title">
                <div class="stats-heading">
                    <h3 id="stats-title">{{ __('inventory_sashes.quick_stats') }}</h3>
                    <span>{{ __('inventory_sashes.sample_data') }}</span>
                </div>
                <dl class="stats-values">
                    <div><dt><i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i> {{ __('inventory_sashes.product_orders') }}</dt><dd>24</dd></div>
                    <div><dt><i class="mdi mdi-package-variant-closed" aria-hidden="true"></i> {{ __('inventory_sashes.units_ordered') }}</dt><dd>36</dd></div>
                    <div><dt><i class="mdi mdi-account-multiple-outline" aria-hidden="true"></i> {{ __('inventory_sashes.customers_ordered') }}</dt><dd>18</dd></div>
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
                <button class="btn btn-success">{{ __('inventory_sashes.save_stages') }}</button>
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
