@extends('inventory_sashes.layout')
@section('page_title', $bundle->name)
@section('content')
<div dir="rtl" class="card card-body shadow-sm border-0 mt-3 text-end">
    <div class="d-flex justify-content-between align-items-center gap-3 mb-4">
        <a href="{{ route('inventory-sashes.bundles.index') }}"><i class="mdi mdi-arrow-right" aria-hidden="true"></i> البكجات</a>
        <a class="btn btn-outline-secondary btn-sm" href="{{ route('inventory-sashes.bundles.edit', $bundle) }}"><i class="mdi mdi-pencil-outline" aria-hidden="true"></i> تعديل البكج</a>
    </div>
    <div class="row g-4">
        <div class="col-md-4">
            <img src="{{ route('inventory-sashes.bundles.image', $bundle) }}" class="w-100 rounded border" style="max-height:22rem;object-fit:contain" alt="صورة {{ $bundle->name }}">
        </div>
        <div class="col-md-8">
            <h2 class="mb-2">{{ $bundle->name }}</h2>
            <div class="text-muted">سعر البكج</div>
            <strong class="fs-3 text-success">{{ $bundle->price }} د.أ</strong>
            <p class="my-3" style="white-space:pre-line;overflow-wrap:anywhere">{{ $bundle->description }}</p>
            <h4>منتجات البكج ({{ $bundle->products->count() }})</h4>
            <ul class="list-group">
                @foreach($bundle->products as $product)
                    <li class="list-group-item"><a href="{{ route('inventory-sashes.products.show', $product) }}">{{ $product->name }}</a></li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
