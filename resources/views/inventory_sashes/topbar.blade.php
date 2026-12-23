<div class="navbar-custom">
    <div class="container-fluid ps-0">
        <ul class="list-unstyled topnav-menu sash-topbar-actions mb-0">
            @if($actingAsEmployee)
                <li>
                    <form class="employee-return" method="POST" action="{{ route('workshop.switch.return') }}">
                        @csrf
                        <button type="submit">
                            <i class="mdi mdi-account-arrow-left-outline" aria-hidden="true"></i>
                            {{ __('inventory_sashes.employee_return') }}
                        </button>
                    </form>
                </li>
            @endif
            @if($isAdmin)
            <li class="d-none d-sm-inline-block">
                <a href="{{ route('workspace.select') }}" class="nav-link waves-effect waves-light"
                    title="{{ __('inventory_sashes.switch_workspace_title') }}" style="font-family: 'Cairo', sans-serif;">
                    <i class="mdi mdi-view-grid-outline me-1"></i>
                    <span class="fw-semibold">{{ __('inventory_sashes.switch_workspace') }}</span>
                </a>
            </li>

            @endif
            <li class="notification-list d-none d-lg-block">
                <a href="javascript:void(0);" class="nav-link waves-effect waves-light" id="light-dark-mode" aria-label="{{ __('inventory_sashes.toggle_theme') }}"
                    type="button">
                    <i class="fe-sun noti-icon"></i>
                </a>
            </li>

            <li class="dropdown notification-list topbar-dropdown">
                <a class="nav-link dropdown-toggle nav-user me-0 waves-effect waves-light" data-bs-toggle="dropdown"
                    href="#" role="button" aria-haspopup="false" aria-expanded="false">
                    @if (Auth::user()->image)
                        <img src="{{ asset('storage/' . Auth::user()->image) }}" alt="user-image"
                            class="rounded-circle" style="width:40px; height:40px; object-fit: cover;">
                    @else
                        @php
                            $initials = collect(explode(' ', Auth::user()->name))
                                ->filter(fn ($part) => strlen($part) > 0)
                                ->take(2)
                                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                                ->implode('');
                        @endphp
                        <span class="rounded-circle d-inline-flex align-items-center justify-content-center"
                            style="width:40px; height:40px; background-color:#0d9488; color:#fff; font-weight:bold; font-size:16px;">
                            {{ $initials ?: 'A' }}
                        </span>
                    @endif
                    <span class="pro-user-name ms-1">
                        {{ Auth::user()->name }} <i class="mdi mdi-chevron-down"></i>
                    </span>
                </a>
                <div class="dropdown-menu dropdown-menu-end profile-dropdown" style="font-family: 'Cairo', sans-serif;">
                    @if($isAdmin)
                    <a href="{{ route('workspace.select') }}" class="dropdown-item notify-item">
                        <i class="mdi mdi-view-grid-outline me-1"></i>
                        <span>{{ __('inventory_sashes.switch_workspace_title') }}</span>
                    </a>
                    <a href="{{ route('admin.dashboard') }}" class="dropdown-item notify-item">
                        <i class="mdi mdi-book-open-page-variant-outline me-1"></i>
                        <span>{{ __('inventory_sashes.notebooks_dashboard') }}</span>
                    </a>
                    <div class="dropdown-divider"></div>
                    @endif
                    <form action="{{ route('auth.logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="dropdown-item notify-item">
                            <i class="fe-log-out me-1"></i>
                            <span>{{ __('inventory_sashes.logout') }}</span>
                        </button>
                    </form>
                </div>
            </li>
        </ul>

        <div class="logo-box">
            <a href="{{ $home }}" class="logo logo-light text-center">
                <span class="logo-sm">
                    <img src="{{ asset('assets/images/Asset 3@4x.png') }}" alt="" height="22">
                </span>
                <span class="logo-lg">
                    <img src="{{ asset('assets/images/Asset 2.svg') }}" alt="" height="16">
                </span>
            </a>
            <a href="{{ $home }}" class="logo logo-dark text-center">
                <span class="logo-sm">
                    <img src="{{ asset('assets/images/Asset 3@4x.png') }}" alt="" height="22">
                </span>
                <span class="logo-lg">
                    <img src="{{ asset('assets/images/Asset 4@4x.png') }}" alt="" height="40">
                </span>
            </a>
        </div>

        <ul class="list-unstyled topnav-menu topnav-menu-left mb-0">
            <li>
                <button class="button-menu-mobile waves-effect" aria-label="{{ __('inventory_sashes.toggle_menu') }}">
                    <i class="fe-menu"></i>
                </button>
            </li>

            <li class="d-none d-lg-flex align-items-center">
                <h4 class="page-title-main" style="font-family: 'Cairo', sans-serif;">
                    @yield('page_title', 'المخزون والأوشحة')
                </h4>
            </li>
        </ul>

        <div class="clearfix"></div>
    </div>
</div>
