@extends('inventory_sashes.layout')
@section('page_title', 'مراحل الإنتاج')
@section('content')
@component('inventory_sashes.partials.list', [
    'title' => 'مراحل الإنتاج وموظفوها', 'icon' => 'mdi-format-list-numbered',
    'createUrl' => route('inventory-sashes.stages.create'), 'createLabel' => 'إضافة مرحلة',
    'columns' => ['الرقم', 'المرحلة', 'الرمز', 'الوصف', 'الموظفون', 'الحالة'],
])
    @foreach($stages as $stage)
        <tr>
            <td>{{ $stage->id }}</td><td class="fw-bold">{{ $stage->name_ar }}</td>
            <td>{{ $stage->code }}</td><td>{{ Str::limit($stage->description, 80) ?: '—' }}</td>
            <td>{{ $stage->users->pluck('name')->join('، ') ?: '—' }}</td>
            <td><span class="badge {{ $stage->is_active ? 'bg-success' : 'bg-secondary' }}">{{ $stage->is_active ? 'فعّالة' : 'متوقفة' }}</span></td>
            <td>@include('inventory_sashes.partials.actions', [
                'label' => $stage->name_ar, 'editUrl' => route('inventory-sashes.stages.edit', $stage), 'deleteUrl' => route('inventory-sashes.stages.destroy', $stage),
            ])</td>
        </tr>
    @endforeach
@endcomponent
@endsection
