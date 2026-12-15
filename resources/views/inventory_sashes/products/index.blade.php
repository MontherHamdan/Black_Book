@extends('inventory_sashes.layout')
@section('page_title', __('inventory_sashes.products'))
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => __('inventory_sashes.products'), 'icon' => 'mdi-school-outline',
    'createUrl' => route('inventory-sashes.products.create'), 'createLabel' => __('inventory_sashes.add_product'),
    'columns' => [__('inventory_sashes.id'), __('inventory_sashes.main_image'), __('inventory_sashes.product'), __('inventory_sashes.product_type'), __('inventory_sashes.category'), __('inventory_sashes.price'), __('inventory_sashes.display_order'), __('inventory_sashes.status'), __('inventory_sashes.description')],
])
    @foreach($products as $product)
        @php($url = route('inventory-sashes.products.show', $product))
        <tr>
            <td>{{ $product->id }}</td>
            <td>
                @if($product->main_image_path)
                    <img class="rounded border" width="60" height="60" style="object-fit:cover" loading="lazy" src="{{ route('inventory-sashes.products.mainImage', $product) }}" alt="{{ $product->name }}">
                @else <span class="text-muted">{{ __('inventory_sashes.no_image') }}</span> @endif
            </td>
            <td>
                <a class="fw-bold d-block mb-1" href="{{ $url }}">{{ $product->name }}</a>
                <button class="btn btn-sm btn-light border" type="button" data-bs-toggle="modal" data-bs-target="#gallery-{{ $product->id }}" aria-label="{{ __('inventory_sashes.gallery_for', ['name' => $product->name]) }}">
                    <i class="mdi mdi-image-multiple-outline" aria-hidden="true"></i> {{ __('inventory_sashes.gallery') }}
                </button>
            </td>
            <td>{{ $product->typeLabel() }}</td>
            <td>{{ $product->category->name }}</td>
            <td data-order="{{ $product->price ?? -1 }}">{{ $product->price === null ? __('inventory_sashes.not_set') : __('inventory_sashes.price_amount', ['amount' => $product->price]) }}</td>
            <td data-order="{{ $product->order_display ?? 4294967296 }}">{{ $product->order_display ?? '—' }}</td>
            <td><span class="badge {{ $product->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $product->is_active ? __('inventory_sashes.active') : __('inventory_sashes.inactive') }}</span></td>
            <td>{{ Str::limit($product->description, 80) ?: '—' }}</td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $product->name,
                'links' => [__('inventory_sashes.product_details') => $url, __('inventory_sashes.stages_and_materials') => $url.'#stages', __('inventory_sashes.reviews') => $url.'#reviews'],
                'editUrl' => route('inventory-sashes.products.edit', $product), 'deleteUrl' => route('inventory-sashes.products.destroy', $product),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@foreach($products as $product)
    <div class="modal fade" id="gallery-{{ $product->id }}" tabindex="-1" aria-labelledby="gallery-title-{{ $product->id }}" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content sash-text-start">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="gallery-title-{{ $product->id }}">{{ __('inventory_sashes.gallery_for', ['name' => $product->name]) }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('inventory_sashes.close') }}"></button>
                </div>
                <div class="modal-body">
                    @include('inventory_sashes.products.gallery', ['media' => $gallery->get($product->id, collect())])
                </div>
            </div>
        </div>
    </div>
@endforeach
@endsection
