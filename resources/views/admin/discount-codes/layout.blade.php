@extends($discountPrefix ? 'inventory_sashes.layout' : 'admin.layout')

@if($discountPrefix)
    @section('page_title', __('workshop.discounts'))
    @push('styles')
        <link rel="stylesheet" href="{{ asset('assets/css/workshop-discounts.css') }}?v={{ filemtime(public_path('assets/css/workshop-discounts.css')) }}">
    @endpush
@endif

@section('content')
    @if($discountPrefix)
        <main class="workshop-discounts">
            <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                <nav class="nav nav-pills" aria-label="الخصومات">
                    <a class="nav-link {{ request()->routeIs('workshop.plans.*') ? '' : 'active' }}"
                       href="{{ route('workshop.discount-codes.index') }}">{{ __('workshop.codes') }}</a>
                    <a class="nav-link {{ request()->routeIs('workshop.plans.*') ? 'active' : '' }}"
                       href="{{ route('workshop.plans.index') }}">{{ __('workshop.plans') }}</a>
                </nav>
                <span>تعديلات الأكواد والخطط مشتركة مع الدفاتر. يُحسب خصم المجموعة هنا من طلبات الملابس فقط.</span>
            </div>
            @if(session('success'))
                <div class="alert alert-success" role="status">{{ session('success') }}</div>
            @endif
            @yield('discountContent')
        </main>
    @else
        @yield('discountContent')
    @endif
@endsection
