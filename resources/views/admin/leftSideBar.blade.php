<div class="left-side-menu">

    <div class="h-100" data-simplebar>

        <!-- User box -->
        <div class="user-box text-center">
            @if(Auth::user()->image)
                <img src="{{ asset('storage/' . Auth::user()->image) }}" alt="user-img" title="{{ Auth::user()->name }}"
                    class="rounded-circle img-thumbnail avatar-md">
            @else
                @php
                    $nameParts = explode(' ', Auth::user()->name);
                    $initials = collect($nameParts)
                        ->filter(function ($part) {
                            return strlen($part) > 0;
                        })
                        ->take(2)
                        ->map(function ($part) {
                            return mb_strtoupper(mb_substr($part, 0, 1));
                        })
                        ->implode('');
                @endphp
                <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-secondary text-white avatar-md"
                    style="width: 50px; height: 50px; font-weight: 400; font-size: 1rem;">
                    {{ $initials ?: 'U' }}
                </div>
            @endif

            <h5 class="mt-2 mb-1 d-block">{{ Auth::user()->name }}</h5>
            <p class="text-muted left-user-info text-capitalize">{{ Auth::user()->role ?? 'No Role' }}</p>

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

        <!--- Sidemenu -->
        <div id="sidebar-menu">
            @php
                $currentUser = Auth::user();
            @endphp

            <ul id="side-menu">
                <li class="menu-title">Navigation</li>

                @if($currentUser->isAdmin() || (\Illuminate\Support\Facades\Schema::hasTable('workshop_staff') && \Illuminate\Support\Facades\DB::table('workshop_staff')->where('user_id',$currentUser->id)->where('active',true)->exists()))
                    <li>
                        <a href="{{ route('workshop.index') }}">
                            <i class="mdi mdi-factory"></i>
                            <span> إدارة المشغل </span>
                        </a>
                    </li>
                @endif

                {{-- Dashboard: الكل يشوفه --}}
                <li>
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="mdi mdi-view-dashboard-outline"></i>
                        <span class="badge bg-success rounded-pill float-end">9+</span>
                        <span> Dashboard </span>
                    </a>
                </li>

                @if($currentUser->isAdmin())
                    <li>
                        <a href="{{ route('workspace.select') }}">
                            <i class="mdi mdi-view-grid-outline"></i>
                            <span> اختيار اللوحة </span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('inventory-sashes.dashboard') }}">
                            <i class="mdi mdi-warehouse"></i>
                            <span> المخزون والأوشحة </span>
                        </a>
                    </li>
                @endif

                <li class="menu-title mt-2">Orders</li>

                {{-- 2. All Orders: متاح للآدمن والمشرف فقط --}}
                @if(auth()->user()->isAdmin() || auth()->user()->isSupervisor())
                    <li>
                        <a href="{{ route('all-orders.index') }}">
                            <i class="mdi mdi-format-list-bulleted"></i>
                            <span> All Orders </span>
                        </a>
                    </li>
                @endif

                {{-- 1. Orders: متاح للجميع (آدمن، مشرف، مصمم، طابع) --}}
                <li>
                    <a href="{{ route('orders.index') }}">
                        <i class="mdi mdi-cart-outline"></i>
                        <span> Orders </span>
                    </a>
                </li>

                {{-- Trashed Orders: Admin only --}}
                @if(auth()->user()->isAdmin())
                    <li>
                        <a href="{{ route('orders.trashed') }}">
                            <i class="mdi mdi-trash-can-outline"></i>
                            <span> Trashed Orders </span>
                        </a>
                    </li>
                @endif



                {{-- 3. Notebook Binding: متاح للآدمن، المشرف، والطابع --}}
                @if(auth()->user()->isAdmin() || auth()->user()->isSupervisor() || auth()->user()->isPrinter())
                    <li>
                        <a href="{{ route('notebook-binding.index') }}">
                            <i class="mdi mdi-book-open-variant"></i>
                            <span> Notebook Binding </span>
                        </a>
                    </li>
                @endif

                {{-- 4. Delivery Dispatch: متاح للآدمن والمشرف فقط --}}
                @if(auth()->user()->isAdmin() || auth()->user()->isSupervisor())
                    <li>
                        <a href="{{ route('delivery-dispatch.index') }}">
                            <i class="mdi mdi-truck-delivery-outline"></i>
                            <span> Delivery Dispatch </span>
                        </a>
                    </li>
                @endif

                {{-- باقي القوائم فقط للـ Admin --}}
                @if($currentUser->isAdmin())
                    <li class="menu-title mt-2">Pages</li>

                    <li>
                        <a href="{{ route('book-types.index') }}">
                            <i class="mdi mdi-book-open-page-variant-outline"></i>
                            <span> Book Type </span>
                        </a>
                    </li>

                    <li>
                        <a href="#bookDesign" data-bs-toggle="collapse">
                            <i class="mdi mdi-pencil-box-outline"></i>
                            <span> Book Design </span>
                            <span class="menu-arrow"></span>
                        </a>
                        <div class="collapse" id="bookDesign">
                            <ul class="nav-second-level">
                                <li>
                                    <a href="{{ route('book-designs.index') }}">
                                        <i class="mdi mdi-book-edit-outline"></i>
                                        Book Design
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route('categories.index') }}">
                                        <i class="mdi mdi-shape-outline"></i>
                                        Categories
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route('subcategories.index') }}">
                                        <i class="mdi mdi-shape-plus-outline"></i>
                                        Sub Categories
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <li>
                        <a href="{{ route('book-decorations.index') }}">
                            <i class="mdi mdi-format-color-fill"></i>
                            <span> Book Decoration </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('page-options.index') }}">
                            <i class="mdi mdi-book-open-page-variant-outline"></i>
                            <span> Page Options </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('governorates.index') }}">
                            <i class="mdi mdi-map-marker-outline"></i>
                            <span> Governorates </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('discount-codes.index') }}">
                            <i class="mdi mdi-tag-outline"></i>
                            <span> Discount Codes </span>
                        </a>
                    </li>

                    <li>
                        <a href="#svgsMenu" data-bs-toggle="collapse">
                            <i class="mdi mdi-vector-triangle"></i>
                            <span> SVG's </span>
                            <span class="menu-arrow"></span>
                        </a>
                        <div class="collapse" id="svgsMenu">
                            <ul class="nav-second-level">
                                <li>
                                    <a href="{{ route('svg-categories.index') }}">
                                        <i class="mdi mdi-format-list-bulleted-type"></i>
                                        SVG Categories
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route('svgs.index') }}">
                                        <i class="mdi mdi-vector-square"></i>
                                        SVG Library
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route('svg-names.index') }}">
                                        <i class="mdi mdi-account-box-outline"></i>
                                        SVG Names
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </li>

                    <li>
                        <a href="{{ route('universities.index') }}">
                            <i class="mdi mdi-school-outline"></i>
                            <span> Universities </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('diplomas.index') }}">
                            <i class="mdi mdi-office-building-outline"></i>
                            <span> Colleges </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('videos.index') }}">
                            <i class="mdi mdi-video-outline"></i>
                            <span> Videos </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('specialized-departments.index') }}">
                            <i class="mdi mdi-domain"></i>
                            <span> Specialized Departments </span>
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('plans.index') }}">
                            <i class="mdi mdi-clipboard-list-outline"></i>
                            <span> Plans </span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('countries.index') }}">
                            <i class="mdi mdi-earth"></i>
                            <span> Countries </span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('statistics.index') }}">
                            <i class="mdi mdi-chart-box-outline"></i>
                            <span> Statistics </span>
                        </a>
                    </li>
                    <li class="menu-title mt-2">Manager</li>

                    <li>
                        <a href="{{ route('users.index') }}">
                            <i class="mdi mdi-account-group-outline"></i>
                            <span> Users </span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('designer-accounting.index') }}">
                            <i class="mdi mdi-cash-multiple"></i>
                            <span> Designer Accounts </span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('phone-numbers.index') }}">
                            <i class="mdi mdi-phone-outline"></i>
                            <span> Phone Numbers </span>
                        </a>
                    </li>
                @endif
            </ul>
        </div>
        <!-- End Sidebar -->

        <div class="clearfix"></div>

    </div>
    <!-- Sidebar -left -->

</div>
