@extends('inventory_sashes.layout')
@section('page_title', $item->exists ? 'تعديل المادة' : 'إضافة مادة')
@section('content')
<div dir="rtl" class="card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="text-primary mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    <form method="POST" action="{{ $item->exists ? route('inventory-sashes.stock.update', $item) : route('inventory-sashes.stock.store') }}">
        @csrf
        @if($item->exists) @method('PATCH') @endif
        <div class="row g-3 mb-4">
            <label class="col-md-6 fw-bold">اسم المادة<input class="form-control mt-1" name="name" maxlength="150" value="{{ old('name', $item->name) }}" required></label>
            <label class="col-md-6 fw-bold">طريقة الحساب<select class="form-select mt-1" name="is_measured" data-search-select="ابحث عن طريقة الحساب">
                <option value="0">بالعدد</option><option value="1" @selected(old('is_measured', $item->is_measured))>بالقياس</option>
            </select></label>
            <label class="col-md-6 fw-bold">الوحدة<input class="form-control mt-1" name="unit" maxlength="40" value="{{ old('unit', $item->unit) }}" required></label>
            <label class="col-md-6 fw-bold">الرصيد<input class="form-control mt-1" type="number" name="quantity" min="0" step="0.0001" value="{{ old('quantity', $item->quantity ?? 0) }}" required></label>
        </div>
        <button class="btn btn-success px-4">حفظ المادة</button>
        <a class="btn btn-light" href="{{ route('inventory-sashes.stock.index') }}">رجوع</a>
    </form>
</div>
@endsection
