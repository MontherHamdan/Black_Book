<div class="left-side-menu">
    <div class="h-100" data-simplebar>
        <div class="user-box text-center">
            @if (Auth::user()->image)
                <img src="{{ asset('storage/' . Auth::user()->image) }}" alt="user-img" title="{{ Auth::user()->name }}"
                    class="rounded-circle img-thumbnail avatar-md">
            @else
                @php
                    $initials = collect(explode(' ', Auth::user()->name))
                        ->filter(fn ($part) => strlen($part) > 0)
                        ->take(2)
                        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
                        ->implode('');
                @endphp
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white avatar-md"
                    style="width: 50px; height: 50px; font-weight: 600; font-size: 1rem; background: #0d9488;">
                    {{ $initials ?: 'A' }}
                </div>
            @endif

            <h5 class="mt-2 mb-1 d-block">{{ Auth::user()->name }}</h5>
            <p class="text-muted left-user-info text-capitalize">{{ Auth::user()->role ?? 'Admin' }}</p>

            <div class="dropdown">
                <a href="#" class="text-muted left-user-info" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="mdi mdi-cog"></i>
                </a>
                <div class="dropdown-menu user-pro-dropdown">
                    <form action="{{ route('auth.logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="dropdown-item notify-item">
                            <i class="fe-log-out me-1"></i>
                            <span>Logout</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div id="sidebar-menu" style="font-family: 'Cairo', sans-serif;">
            <ul id="side-menu">
                <li class="menu-title">المخزون والأوشحة</li>

                <li>
                    <a href="{{ route('inventory-sashes.dashboard') }}" class="{{ request()->routeIs('inventory-sashes.dashboard') ? 'active' : '' }}">
                        <i class="mdi mdi-view-dashboard-outline"></i>
                        <span> الرئيسية </span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('inventory-sashes.stages.index') }}" class="{{ request()->routeIs('inventory-sashes.stages.*') ? 'active' : '' }}">
                        <i class="mdi mdi-format-list-numbered"></i>
                        <span> مراحل الإنتاج وموظفوها </span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('inventory-sashes.stock.index') }}" class="{{ request()->routeIs('inventory-sashes.stock.*') ? 'active' : '' }}">
                        <i class="mdi mdi-warehouse"></i><span> المخزون </span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('inventory-sashes.products.index') }}" class="{{ request()->routeIs('inventory-sashes.products.*') ? 'active' : '' }}">
                        <i class="mdi mdi-school-outline"></i><span> الأوشحة ومنتجات التخرج </span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('inventory-sashes.categories.index') }}" class="{{ request()->routeIs('inventory-sashes.categories.*') ? 'active' : '' }}">
                        <i class="mdi mdi-tag-multiple-outline"></i><span> تصنيفات المنتجات </span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('inventory-sashes.bundles.index') }}" class="{{ request()->routeIs('inventory-sashes.bundles.*') ? 'active' : '' }}">
                        <i class="mdi mdi-package-variant"></i><span> البكجات </span>
                    </a>
                </li>

                <li class="menu-title mt-2">التنقل</li>

                <li>
                    <a href="{{ route('workspace.select') }}">
                        <i class="mdi mdi-view-grid-outline"></i>
                        <span> اختيار اللوحة </span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="mdi mdi-book-open-page-variant-outline"></i>
                        <span> لوحة تحكم الدفاتر </span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="clearfix"></div>
    </div>
</div>
