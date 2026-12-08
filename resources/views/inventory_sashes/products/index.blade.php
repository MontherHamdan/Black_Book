@extends('inventory_sashes.layout')
@section('page_title', 'الأوشحة ومنتجات التخرج')
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => 'الأوشحة ومنتجات التخرج', 'icon' => 'mdi-school-outline',
    'createUrl' => route('inventory-sashes.products.create'), 'createLabel' => 'إضافة منتج',
    'columns' => ['الرقم', 'الصورة الرئيسية', 'المنتج', 'التصنيف', 'السعر', 'ترتيب الظهور', 'الحالة', 'الوصف'],
])
    @foreach($products as $product)
        @php($url = route('inventory-sashes.products.show', $product))
        <tr>
            <td>{{ $product->id }}</td>
            <td>
                @if($product->main_image_path)
                    <img class="rounded border" width="60" height="60" style="object-fit:cover" loading="lazy" src="{{ route('inventory-sashes.products.mainImage', $product) }}" alt="{{ $product->name }}">
                @else <span class="text-muted">بدون صورة</span> @endif
            </td>
            <td>
                <a class="fw-bold d-block mb-1" href="{{ $url }}">{{ $product->name }}</a>
                <button class="btn btn-sm btn-light border" type="button" data-bs-toggle="modal" data-bs-target="#gallery-{{ $product->id }}" aria-label="معرض {{ $product->name }}">
                    <i class="mdi mdi-image-multiple-outline" aria-hidden="true"></i> معرض المنتج
                </button>
            </td>
            <td>{{ $product->category->name }}</td>
            <td data-order="{{ $product->price ?? -1 }}">{{ $product->price === null ? 'غير محدد' : $product->price.' د.أ' }}</td>
            <td data-order="{{ $product->order_display ?? 4294967296 }}">{{ $product->order_display ?? '—' }}</td>
            <td><span class="badge {{ $product->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $product->is_active ? 'فعّال' : 'غير فعّال' }}</span></td>
            <td>{{ Str::limit($product->description, 80) ?: '—' }}</td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $product->name,
                'links' => ['تفاصيل المنتج' => $url, 'المراحل والمواد' => $url.'#stages', 'آراء العملاء' => $url.'#reviews'],
                'editUrl' => route('inventory-sashes.products.edit', $product), 'deleteUrl' => route('inventory-sashes.products.destroy', $product),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@foreach($products as $product)
    <div class="modal fade" id="gallery-{{ $product->id }}" tabindex="-1" aria-labelledby="gallery-title-{{ $product->id }}" aria-hidden="true" dir="rtl">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content text-end">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="gallery-title-{{ $product->id }}">معرض {{ $product->name }}</h5>
                    <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body">
                    @include('inventory_sashes.products.gallery', ['media' => $gallery->get($product->id, collect())])
                </div>
            </div>
        </div>
    </div>
@endforeach
@endsection
