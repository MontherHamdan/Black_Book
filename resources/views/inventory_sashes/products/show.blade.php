@extends('inventory_sashes.layout')
@section('page_title', $product->name)
@section('content')
<div class="product-sheet product-overview card card-body mt-3 sash-text-start">
    <header class="product-heading">
        <div class="product-heading-copy">
            <a class="product-back" href="{{ route('inventory-sashes.products.index') }}"><i class="mdi {{ app()->isLocale('ar') ? 'mdi-arrow-right' : 'mdi-arrow-left' }}"></i> {{ __('inventory_sashes.graduation_products') }}</a>
            <h2>{{ $product->name }}</h2>
            <span class="product-category"><i class="mdi mdi-tag-outline" aria-hidden="true"></i> {{ $product->category->name }}</span>
            <span class="product-category ms-2"><i class="mdi mdi-shape-outline" aria-hidden="true"></i> {{ $product->typeLabel() }}</span>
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
            @if($product->colors->isNotEmpty())
                <section class="product-description mt-3">
                    <h3>{{ __('inventory_sashes.product_colors') }}</h3>
                    <ul class="d-flex flex-wrap gap-2 list-unstyled mt-3 mb-0">
                        @foreach($product->colors as $color)
                            <li class="d-flex align-items-center gap-2 border rounded p-2">
                                <span class="rounded-circle border" style="width:1.5rem;height:1.5rem;background-color:{{ $color->hex }}" aria-hidden="true"></span>
                                <strong>{{ $color->name }}</strong>
                                @if($color->images->isNotEmpty())
                                    <div class="d-flex gap-2 flex-wrap">
                                        @foreach($color->images->sortByDesc(fn ($image) => $image->path === $color->image_path) as $image)
                                            @php
                                                $isPrimary = $image->path === $color->image_path;
                                                $imageUrl = $isPrimary
                                                    ? route('inventory-sashes.products.colorImage', [$product, $color])
                                                    : route('inventory-sashes.products.colorGalleryImage', [$product, $color, $image]);
                                            @endphp
                                            <a class="text-center small" href="{{ $imageUrl }}" target="_blank" rel="noopener">
                                                <img src="{{ $imageUrl }}" alt="{{ __('inventory_sashes.image_for', ['name' => $color->name]) }}" width="56" height="56" class="rounded d-block mx-auto" style="object-fit:cover" loading="lazy">
                                                @if($isPrimary){{ __('inventory_sashes.main_image') }}@endif
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if($product->product_type === 'graduation_wear')
                <section class="mt-4">
                    <h3>{{ __('inventory_sashes.customization') }}</h3>
                    <p>{{ __('inventory_sashes.wear_'.($product->wear_kind ?? 'other')) }}
                        @if($product->extra_placement_price !== null)
                            · {{ __('inventory_sashes.extra_placement_price') }} <bdi>{{ $product->extra_placement_price }}</bdi>
                        @endif
                    </p>
                    @foreach($product->optionGroups as $group)
                        <strong>{{ $group->name }}</strong> · {{ __('inventory_sashes.answer_'.($group->is_required ? 'required' : 'optional')) }}
                        <div class="d-flex gap-2 flex-wrap mt-2 mb-3">
                            @foreach($group->values as $value)
                                <div class="rounded border p-2 d-flex gap-2 align-items-center">
                                    @if($value->image_path)
                                        <img width="48" height="48" style="object-fit:contain" src="{{ route('inventory-sashes.products.optionImage', [$product, $value]) }}" alt="">
                                    @endif
                                    @if($value->hex)
                                        <span class="rounded-circle border" style="width:1.3rem;height:1.3rem;background-color:{{ $value->hex }}"></span>
                                    @endif
                                    {{ $value->name }} {{ $value->note }}
                                    @if($value->price_delta > 0)<bdi>+{{ $value->price_delta }} JD</bdi>@endif
                                    @if($value->is_default)<small class="badge bg-success">{{ __('inventory_sashes.option_default') }}</small>@endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </section>
            @endif
            @if($product->questions->isNotEmpty())
                <details class="product-description mt-3">
                    <summary class="fw-semibold">{{ __('inventory_sashes.preview_customer_questions') }}</summary>
                    <div class="d-grid gap-3 mt-3">
                        @foreach($product->questions as $question)
                            <label class="d-block">
                                <span class="form-label fw-semibold d-block">{{ $question->prompt }}</span>
                                <input type="text" class="form-control" placeholder="{{ __('inventory_sashes.customer_question_answer') }}" required>
                                <span class="form-text">{{ __('inventory_sashes.required_answer') }}</span>
                            </label>
                        @endforeach
                    </div>
                </details>
            @endif
            @if($product->detailedQuestions->isNotEmpty())
                <details class="product-description mt-3">
                    <summary class="fw-semibold">{{ __('inventory_sashes.detailed_questions') }}</summary>
                    <div class="d-grid gap-3 mt-3">
                        @foreach($product->detailedQuestions as $question)
                            <fieldset class="border rounded p-3">
                                <legend class="float-none w-auto px-1 fs-6 fw-semibold m-0">{{ $question->prompt }}</legend>
                                <p class="form-text mt-0">{{ __('inventory_sashes.answer_'.$question->answer_type) }} · {{ __('inventory_sashes.answer_'.($question->is_required ? 'required' : 'optional')) }}</p>
                                @if($question->show_when_value_id)
                                    <p>{{ __('inventory_sashes.show_when') }} {{ $product->optionGroups->flatMap->values->firstWhere('id', $question->show_when_value_id)?->name }}</p>
                                @endif
                                @if($question->is_placement)<small>{{ __('inventory_sashes.is_placement') }}</small>@endif
                                @if($question->illustration_path)
                                    <a class="d-inline-block mb-2" href="{{ route('inventory-sashes.products.questionIllustration', [$product, $question]) }}" target="_blank" rel="noopener">
                                        <img class="img-fluid rounded" width="240" src="{{ route('inventory-sashes.products.questionIllustration', [$product, $question]) }}" alt="{{ __('inventory_sashes.question_illustration') }}">
                                    </a>
                                @endif
                                @if($question->answer_type !== 'image')
                                    <label class="d-block mb-2">
                                        {{ __('inventory_sashes.customer_question_answer') }}
                                        <input type="{{ $question->answer_type === 'number' ? 'number' : 'text' }}" class="form-control" @required($question->is_required)>
                                    </label>
                                @endif
                                @if(in_array($question->answer_type, ['image', 'both']))
                                    <label class="d-block">
                                        {{ __('inventory_sashes.answer_image_upload') }}
                                        <input type="file" class="form-control" accept="image/*" @required($question->is_required)>
                                    </label>
                                @endif
                            </fieldset>
                        @endforeach
                    </div>
                </details>
            @endif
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
