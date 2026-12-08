@extends('inventory_sashes.layout')
@section('page_title', 'البكجات')
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => 'البكجات', 'icon' => 'mdi-package-variant',
    'createUrl' => route('inventory-sashes.bundles.create'), 'createLabel' => 'إضافة بكج',
    'columns' => ['صورة البكج', 'اسم البكج', 'عدد المنتجات', 'سعر البكج', 'الوصف'],
])
    @foreach($bundles as $bundle)
        @php($url = route('inventory-sashes.bundles.show', $bundle))
        <tr>
            <td><img class="rounded" width="60" height="60" style="object-fit:cover" loading="lazy" src="{{ route('inventory-sashes.bundles.image', $bundle) }}" alt=""></td>
            <td><a class="fw-bold" href="{{ $url }}">{{ $bundle->name }}</a></td>
            <td>{{ $bundle->products_count }}</td>
            <td data-order="{{ $bundle->price }}">{{ $bundle->price }} د.أ</td>
            <td>{{ Str::limit($bundle->description, 80) }}</td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $bundle->name, 'links' => ['تفاصيل البكج' => $url],
                'editUrl' => route('inventory-sashes.bundles.edit', $bundle),
                'deleteUrl' => route('inventory-sashes.bundles.destroy', $bundle),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@endsection
