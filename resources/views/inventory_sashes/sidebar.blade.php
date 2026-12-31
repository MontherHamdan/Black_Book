@php
    $sections = [
        'workshop' => ['workshop.workshop', 'briefcase-outline'],
        'discounts' => ['workshop.discounts', 'ticket-percent-outline'],
        'office' => ['workshop.office', 'account-group-outline'],
        'catalog' => ['workshop.catalog', 'package-variant-closed'],
        'navigation' => ['inventory_sashes.navigation', 'compass-outline'],
    ];
    $menu = [];
    if ($isAdmin || request()->attributes->get('workshopBags')) {
        $cutOnly = request()->attributes->get('workshopCutOnly');
        $menu['workshop'][] = [$cutOnly ? 'أوامر القص' : 'workshop.bags', $cutOnly ? 'content-cut' : 'qrcode-scan', route('workshop.bags'), request()->routeIs('workshop.bags*', 'workshop.season*')];
    }
    if ($isAdmin || array_filter($access)) {
        $menu['workshop'][] = ['workshop.orders', 'clipboard-list-outline', route('workshop.orders'), request()->routeIs('workshop.orders', 'workshop.order', 'workshop.order.new', 'workshop.order.edit')];
    }
    if ($isAdmin || $access['supervise']) {
        $menu['workshop'][] = ['workshop.production', 'factory', route('workshop.production'), request()->routeIs('workshop.production', 'workshop.production.new')];
        $menu['workshop'][] = ['workshop.inventory', 'package-variant-closed', route('workshop.inventory'), request()->routeIs('workshop.inventory*')];
    }
    $current = request()->routeIs('workshop.index') ? $view : null;
    $onHelp = ($isAdmin || $access['follow']) && in_array($current, ['help', 'answered'], true);
    if ($isAdmin) {
        $menu['workshop'][] = ['workshop.tasks', 'account-group-outline', route('workshop.index', ['view' => 'tasks']), in_array($current, ['tasks', 'unassigned', 'assigned'], true)];
        $menu['workshop'][] = ['workshop.reviews', 'clipboard-check-outline', route('workshop.index', ['view' => 'approvals']), in_array($current, ['approvals', 'reports'], true)];
    } else {
        $menu['workshop'][] = ['المهام والمتابعة', 'format-list-checks', $home, request()->routeIs('workshop.index') && !$onHelp];
    }
    if ($isAdmin || $access['follow']) {
        $menu['workshop'][] = ['workshop.help', 'help-circle-outline', route('workshop.index', ['view' => 'help']), $onHelp];
    }
    if ($isAdmin || $access['supervise'] || $access['follow']) {
        $menu['workshop'][] = ['workshop.locations', 'layers-outline', route('workshop.locations'), request()->routeIs('workshop.locations')];
    }
    if ($isAdmin) {
        $menu['discounts'][] = ['workshop.codes', 'ticket-percent-outline', route('workshop.discount-codes.index'), request()->routeIs('workshop.discount-codes.*', 'workshop.group*')];
        $menu['discounts'][] = ['workshop.plans', 'layers-triple-outline', route('workshop.plans.index'), request()->routeIs('workshop.plans.*')];
        $menu['office'][] = ['workshop.staff', 'account-cash-outline', route('workshop.staff'), request()->routeIs('workshop.staff')];
    }
    $menu['office'][] = ['workshop.statement', 'wallet-outline', route('workshop.statement'), request()->routeIs('workshop.statement')];
    if ($isAdmin) {
        foreach (['stock' => 'warehouse', 'products' => 'school-outline', 'categories' => 'tag-multiple-outline',
            'bundles' => 'package-variant', 'stages' => 'format-list-numbered'] as $key => $icon) {
            $menu['catalog'][] = ['inventory_sashes.'.($key === 'stages' ? 'stages_and_staff' : $key), $icon,
                route('inventory-sashes.'.$key.'.index'), request()->routeIs('inventory-sashes.'.$key.'.*')];
        }
        $menu['navigation'][] = ['inventory_sashes.select_workspace', 'view-grid-outline', route('workspace.select'), false];
        $menu['navigation'][] = ['inventory_sashes.notebooks_dashboard', 'book-open-page-variant-outline', route('admin.dashboard'), false];
    }
@endphp
<div class="left-side-menu">
    <div class="h-100" data-simplebar>
        <div class="user-box text-center">
            @include('inventory_sashes.avatar')
            <strong class="d-block mt-2 mb-1">{{ auth()->user()->name }}</strong>
            <div class="left-user-info text-muted">{{ $isAdmin ? __('inventory_sashes.admin') : 'فريق المشغل' }}</div>
        </div>
        @if($isAdmin || $actingAsEmployee)
            <button type="button" class="employee-toggle" data-switch-employee aria-haspopup="dialog" aria-label="{{ $switchLabel }}" title="{{ $switchLabel }}">
                <i class="mdi mdi-account-switch-outline" aria-hidden="true"></i>
                <span>{{ $switchLabel }}</span>
            </button>
        @endif
        <nav id="sidebar-menu" aria-label="{{ __('inventory_sashes.navigation') }}">
            @if($isAdmin)
                <a class="sash-nav-item" href="{{ $home }}" @if(request()->routeIs('inventory-sashes.dashboard')) aria-current="page" @endif>
                    <i class="mdi mdi-view-dashboard-outline" aria-hidden="true"></i>
                    <span>{{ __('inventory_sashes.home') }}</span>
                </a>
            @endif
            @foreach($menu as $key => $links)
                @php
                    [$title, $sectionIcon] = $sections[$key];
                    $expanded = in_array(true, array_column($links, 3), true);
                @endphp
                <button type="button" class="sash-nav-item" data-bs-toggle="collapse"
                        data-bs-target="#sash-nav-{{ $key }}" aria-controls="sash-nav-{{ $key }}"
                        aria-expanded="{{ $expanded ? 'true' : 'false' }}">
                    <i class="mdi mdi-{{ $sectionIcon }}" aria-hidden="true"></i>
                    <span>{{ __($title) }}</span>
                    <i class="mdi mdi-chevron-down sash-nav-arrow" aria-hidden="true"></i>
                </button>
                <div id="sash-nav-{{ $key }}" @class(['collapse', 'show' => $expanded])>
                    <ul class="sash-nav-links">
                        @foreach($links as [$label, $icon, $url, $active])
                            <li>
                                <a class="sash-nav-item" href="{{ $url }}" @if($active) aria-current="page" @endif>
                                    <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>
                                    <span>{{ __($label) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>
    </div>
</div>
