@extends('inventory_sashes.layout')
@section('page_title', __('inventory_sashes.stock_items'))
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => __('inventory_sashes.stock_items'), 'icon' => 'mdi-warehouse',
    'createUrl' => route('inventory-sashes.stock.create'), 'createLabel' => __('inventory_sashes.add_stock'),
    'columns' => [__('inventory_sashes.id'), __('inventory_sashes.stock_item'), __('inventory_sashes.counting_method'), __('inventory_sashes.unit'), __('inventory_sashes.balance')],
])
    @foreach($items as $item)
        <tr>
            <td>{{ $item->id }}</td><td class="fw-bold">{{ $item->name }}</td>
            <td>{{ $item->is_measured ? __('inventory_sashes.by_measurement') : __('inventory_sashes.by_count') }}</td><td>{{ $item->unit }}</td>
            <td><span class="badge bg-soft-success text-success fs-6">{{ $item->quantity }}</span></td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $item->name, 'editUrl' => route('inventory-sashes.stock.edit', $item), 'deleteUrl' => route('inventory-sashes.stock.destroy', $item),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@endsection
