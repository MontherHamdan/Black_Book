@extends('inventory_sashes.layout')
@section('page_title', __($item->exists ? 'inventory_sashes.edit_stock' : 'inventory_sashes.add_stock'))
@section('content')
<div dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" class="card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="text-primary mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    <form method="POST" action="{{ $item->exists ? route('inventory-sashes.stock.update', $item) : route('inventory-sashes.stock.store') }}">
        @csrf
        @if($item->exists) @method('PATCH') @endif
        <div class="row g-3 mb-4">
            <label class="col-md-6 fw-bold">{{ __('inventory_sashes.stock_name') }}<input class="form-control mt-1" name="name" maxlength="150" value="{{ old('name', $item->name) }}" required></label>
            <label class="col-md-6 fw-bold">{{ __('inventory_sashes.counting_method') }}<select class="form-select mt-1" name="is_measured" data-search-select="{{ __('inventory_sashes.search_counting_method') }}">
                <option value="0">{{ __('inventory_sashes.by_count') }}</option><option value="1" @selected(old('is_measured', $item->is_measured))>{{ __('inventory_sashes.by_measurement') }}</option>
            </select></label>
            <label class="col-md-6 fw-bold">{{ __('inventory_sashes.unit') }}<input class="form-control mt-1" name="unit" maxlength="40" value="{{ old('unit', $item->unit) }}" required></label>
            <label class="col-md-6 fw-bold">{{ __('inventory_sashes.balance') }}<input class="form-control mt-1" type="number" name="quantity" min="0" step="0.0001" value="{{ old('quantity', $item->quantity ?? 0) }}" required></label>
        </div>
        <button class="btn btn-success px-4">{{ __('inventory_sashes.save_stock') }}</button>
        <a class="btn btn-light" href="{{ route('inventory-sashes.stock.index') }}">{{ __('inventory_sashes.back') }}</a>
    </form>
</div>
@endsection
