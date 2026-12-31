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
            <li class="notification-list d-none d-lg-block">
                <a href="javascript:void(0);" class="nav-link waves-effect waves-light" id="light-dark-mode" aria-label="{{ __('inventory_sashes.toggle_theme') }}"
                    type="button">
                    <i class="fe-sun noti-icon"></i>
                </a>
            </li>

            <li class="dropdown notification-list topbar-dropdown">
                <a class="nav-link dropdown-toggle nav-user me-0 waves-effect waves-light" data-bs-toggle="dropdown"
                    href="#" role="button" aria-label="{{ auth()->user()->name }}" aria-haspopup="true" aria-expanded="false">
                    @include('inventory_sashes.avatar')
                    <span class="pro-user-name ms-1">
                        {{ Auth::user()->name }} <i class="mdi mdi-chevron-down"></i>
                    </span>
                </a>
                <div class="dropdown-menu dropdown-menu-end profile-dropdown">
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

            <li class="d-none d-sm-flex align-items-center gap-3">
                <h4 class="page-title-main mb-0 d-none d-lg-block">
                    @yield('page_title', 'المخزون والأوشحة')
                </h4>
                @if($isAdmin)
                    <a href="{{ route('workspace.select') }}" class="btn btn-sm btn-soft-primary rounded-pill px-3 sash-switch"
                        title="{{ __('inventory_sashes.switch_workspace_title') }}">
                        <i class="mdi mdi-view-grid-outline me-1" aria-hidden="true"></i>
                        {{ __('inventory_sashes.switch_workspace') }}
                    </a>
                @endif
            </li>
        </ul>

        <div class="clearfix"></div>
    </div>
</div>
