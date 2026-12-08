@extends('inventory_sashes.layout')
@section('page_title', $category->exists ? 'تعديل التصنيف' : 'إضافة تصنيف')
@section('content')
<div dir="rtl" class="card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="mb-4">@yield('page_title')</h4>
    @include('inventory_sashes.validation')
    <form method="post" action="{{ $category->exists ? route('inventory-sashes.categories.update', $category) : route('inventory-sashes.categories.store') }}">
        @csrf
        @if($category->exists) @method('PUT') @endif
        <label class="form-label fw-bold" for="category-name">اسم التصنيف</label>
        <input class="form-control mb-3" name="name" id="category-name" maxlength="150" value="{{ old('name', $category->name) }}" required>
        <button class="btn btn-success">حفظ التصنيف</button>
        <a class="btn btn-light" href="{{ route('inventory-sashes.categories.index') }}">رجوع</a>
    </form>
</div>
@endsection
