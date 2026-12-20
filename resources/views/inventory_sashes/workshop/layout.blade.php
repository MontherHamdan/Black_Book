@extends('inventory_sashes.layout')

@section('page_title', __('workshop.workshop'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/workshop.css') }}?v={{ filemtime(public_path('assets/css/workshop.css')) }}">
@endpush

@section('content')
<main @class(['workshop sash-text-start', 'ws-employee' => $employeeDesk ?? false])>
    @if($p['admin'])
        <a class="ws-home" href="{{ route('inventory-sashes.dashboard') }}"><i class="mdi mdi-arrow-right" aria-hidden="true"></i> رجوع للرئيسية</a>
    @endif
    @hasSection('workshop_heading')
        @yield('workshop_heading')
    @else
        <div class="ws-row heading"><h1>@yield('title')</h1>@yield('actions')</div>
    @endif
    @if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="notice warn" role="alert">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>@endif
    @yield('workshop_content')
</main>
@endsection

@push('scripts')
<script>
document.querySelector('.workshop').addEventListener('submit', async event => {
    if (event.defaultPrevented) return;
    const form = event.target;
    const button = event.submitter || form.querySelector('button[type="submit"],button:not([type])');
    if (form.dataset.confirm) {
        event.preventDefault();
        const confirmed = window.Swal
            ? (await Swal.fire({
                titleText: 'تأكيد الإجراء',
                text: form.dataset.confirm,
                showCancelButton: true,
                confirmButtonText: button.textContent.trim(),
                cancelButtonText: 'إلغاء',
                focusCancel: true,
                cancelButtonColor: '#525f75',
                customClass: {
                    container: 'ws-backdrop',
                    popup: 'ws-confirm',
                    confirmButton: button.classList.contains('danger') ? 'ws-destructive' : ''
                }
            })).isConfirmed
            : window.confirm(form.dataset.confirm);
        if (!confirmed) return;
        form.submit();
    }
    if (button) {
        button.disabled = true;
        setTimeout(() => button.disabled = false, 3000);
    }
});
</script>
@endpush
