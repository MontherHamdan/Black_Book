<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}" class="inventory-sashes">
@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/libs/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/sash-select.css') }}">
    <link rel="stylesheet" href="{{ asset('css/inventory-sashes.css') }}?v={{ filemtime(public_path('css/inventory-sashes.css')) }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
@endpush
@include('admin.head')

@php
    $access = request()->attributes->get('workshop');
    $isAdmin = auth()->user()->isAdmin();
    $actingAsEmployee = request()->attributes->get('workshopImpersonating', false);
    $switchLabel = __('inventory_sashes.'.($actingAsEmployee ? 'switch_employee' : 'enter_employee'));
    $home = route($isAdmin ? 'inventory-sashes.dashboard' : 'workshop.index');
@endphp
<body data-sash-no-results="{{ __('inventory_sashes.no_matching_results') }}">
    <div id="wrapper">
        @include('inventory_sashes.topbar')
        @include('inventory_sashes.sidebar')

        <div class="content-page">
            <div class="content">
                <div class="container-fluid">
                    @if($actingAsEmployee)
                        <div class="employee-session d-print-none">
                            <div>
                                <strong>{{ __('inventory_sashes.employee_active', ['name' => auth()->user()->name]) }}</strong>
                                <span>{{ __('inventory_sashes.employee_live') }}</span>
                            </div>
                            <button type="button" data-switch-employee aria-haspopup="dialog">
                                <i class="mdi mdi-account-switch-outline" aria-hidden="true"></i> {{ $switchLabel }}
                            </button>
                        </div>
                    @endif
                    @yield('content')
                </div>
            </div>

            @include('admin.footer')
        </div>
    </div>

    @if($isAdmin || $actingAsEmployee)
        @include('inventory_sashes.employee-switch')
    @endif
    @include('admin.rightSideBar')
    <div class="rightbar-overlay"></div>

    <script src="{{ asset('assets/libs/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/libs/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/libs/simplebar/simplebar.min.js') }}"></script>
    <script src="{{ asset('assets/libs/node-waves/waves.min.js') }}"></script>
    <script src="{{ asset('assets/libs/waypoints/lib/jquery.waypoints.min.js') }}"></script>
    <script src="{{ asset('assets/libs/jquery.counterup/jquery.counterup.min.js') }}"></script>
    <script src="{{ asset('assets/libs/feather-icons/feather.min.js') }}"></script>
    <script src="{{ asset('assets/libs/toastr/build/toastr.min.js') }}"></script>
    <script src="{{ asset('assets/js/pages/toastr.init.js') }}"></script>
    <script src="{{ asset('assets/js/app.js') }}"></script>
    <script src="{{ asset('assets/libs/sweetalert2/sweetalert2.all.min.js') }}"></script>
    <script src="{{ asset('assets/js/pages/sweet-alerts.init.js') }}"></script>

    <script>
        @foreach (['success', 'error', 'warning', 'info'] as $key)
            @if (session($key) && !$access)
                toastr.{{ $key }}(@js(session($key)), @js(__('inventory_sashes.'.$key)), {
                    escapeHtml: true,
                    closeButton: true,
                    progressBar: true,
                    timeOut: 5000
                });
            @endif
        @endforeach
    </script>

    <script src="{{ asset('assets/libs/select2/js/select2.min.js') }}"></script>
    <script src="{{ asset('assets/js/sash-select.js') }}?v={{ filemtime(public_path('assets/js/sash-select.js')) }}"></script>
    @stack('scripts')
</body>

</html>
