@extends('inventory_sashes.layout')
@section('page_title', 'مواد المخزون')
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => 'مواد المخزون', 'icon' => 'mdi-warehouse',
    'createUrl' => route('inventory-sashes.stock.create'), 'createLabel' => 'إضافة مادة',
    'columns' => ['الرقم', 'المادة', 'طريقة الحساب', 'الوحدة', 'الرصيد'],
])
    @foreach($items as $item)
        <tr>
            <td>{{ $item->id }}</td><td class="fw-bold">{{ $item->name }}</td>
            <td>{{ $item->is_measured ? 'بالقياس' : 'بالعدد' }}</td><td>{{ $item->unit }}</td>
            <td><span class="badge bg-soft-success text-success fs-6">{{ $item->quantity }}</span></td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $item->name, 'editUrl' => route('inventory-sashes.stock.edit', $item), 'deleteUrl' => route('inventory-sashes.stock.destroy', $item),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@endsection
