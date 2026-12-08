@extends('inventory_sashes.layout')
@section('page_title', 'تصنيفات المنتجات')
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => 'تصنيفات المنتجات', 'icon' => 'mdi-tag-multiple-outline',
    'createUrl' => route('inventory-sashes.categories.create'), 'createLabel' => 'إضافة تصنيف',
    'columns' => ['اسم التصنيف', 'عدد المنتجات'],
])
    @foreach($categories as $category)
        <tr>
            <td class="fw-bold">{{ $category->name }}</td>
            <td>{{ $category->products_count }}</td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $category->name, 'editUrl' => route('inventory-sashes.categories.edit', $category),
                'deleteUrl' => route('inventory-sashes.categories.destroy', $category),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@endsection
