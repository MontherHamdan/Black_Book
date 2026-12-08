@extends('inventory_sashes.layout')
@section('page_title', $stage->exists ? 'تعديل مرحلة' : 'إضافة مرحلة')
@section('content')
<div dir="rtl" class="card card-body shadow-sm border-0 mt-3 text-end">
    <h4 class="text-primary mb-4">{{ $stage->exists ? 'تعديل مرحلة' : 'إضافة مرحلة' }}</h4>
    <form class="d-flex flex-column" method="POST" action="{{ $stage->exists ? route('inventory-sashes.stages.update', $stage) : route('inventory-sashes.stages.store') }}">
        @csrf
        @if($stage->exists) @method('PUT') @endif
        @if($errors->any())
            <ul class="alert alert-danger">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <label class="mb-3">اسم المرحلة
            <input class="form-control" name="name_ar" maxlength="150" required value="{{ old('name_ar', $stage->name_ar) }}">
        </label>
        <label class="mb-3">رمز المرحلة
            <input class="form-control" name="code" maxlength="50" required value="{{ old('code', $stage->code) }}">
        </label>
        <label class="mb-3">الوصف
            <textarea class="form-control" name="description" maxlength="5000">{{ old('description', $stage->description) }}</textarea>
        </label>
        <div class="mb-3">
            <label class="form-label" for="stage-users">الموظفون التابعون للمرحلة</label>
            @php($members = session()->hasOldInput() ? (array) old('users', []) : ($stage->exists ? $stage->users->modelKeys() : []))
            <select id="stage-users" class="form-select" name="users[]" data-search-select="ابحث عن موظف" multiple>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected(in_array($user->id, $members))>{{ $user->name }}</option>
                @endforeach
            </select>
        </div>
        <input type="hidden" name="is_active" value="0">
        <label class="mb-3"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $stage->is_active))> مرحلة فعّالة</label>
        <div><button class="btn btn-success px-4">حفظ المرحلة</button>
            <a class="btn btn-light" href="{{ route('inventory-sashes.stages.index') }}">رجوع</a></div>
    </form>
</div>
@endsection
