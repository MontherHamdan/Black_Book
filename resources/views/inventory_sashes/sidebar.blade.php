@php
    $menu = [];
    if ($isAdmin) {
        $menu[] = ['inventory_sashes.home', 'view-dashboard-outline', $home, request()->routeIs('inventory-sashes.dashboard')];
    }
    $menu[] = ['workshop.workshop'];
    if ($isAdmin || request()->attributes->get('workshopBags')) {
        $cutOnly = request()->attributes->get('workshopCutOnly');
        $menu[] = [$cutOnly ? 'أوامر القص' : 'workshop.bags', $cutOnly ? 'content-cut' : 'qrcode-scan', route('workshop.bags'), request()->routeIs('workshop.bags*', 'workshop.season*')];
    }
    if ($isAdmin || array_filter($access)) {
        $menu[] = ['workshop.orders', 'clipboard-list-outline', route('workshop.orders'), request()->routeIs('workshop.orders', 'workshop.order', 'workshop.order.new')];
    }
    if ($isAdmin || $access['supervise']) {
        $menu[] = ['workshop.production', 'factory', route('workshop.production'), request()->routeIs('workshop.production', 'workshop.production.new')];
        $menu[] = ['workshop.inventory', 'package-variant-closed', route('workshop.inventory'), request()->routeIs('workshop.inventory*')];
    }
    $current = request()->routeIs('workshop.index') ? request('view', 'tasks') : null;
    $onHelp = ($isAdmin || $access['follow']) && in_array($current, ['help', 'answered'], true);
    if ($isAdmin) {
        $menu[] = ['workshop.tasks', 'account-group-outline', route('workshop.index', ['view' => 'tasks']), in_array($current, ['tasks', 'unassigned', 'assigned'], true)];
        $menu[] = ['workshop.reviews', 'clipboard-check-outline', route('workshop.index', ['view' => 'approvals']), in_array($current, ['approvals', 'reports'], true)];
    } else {
        $menu[] = ['المهام والمتابعة', 'format-list-checks', $home, request()->routeIs('workshop.index') && !$onHelp];
    }
    if ($isAdmin || $access['follow']) {
        $menu[] = ['workshop.help', 'help-circle-outline', route('workshop.index', ['view' => 'help']), $onHelp];
    }
    if ($isAdmin || $access['supervise'] || $access['follow']) {
        $menu[] = ['workshop.locations', 'layers-outline', route('workshop.locations'), request()->routeIs('workshop.locations')];
    }
    if ($isAdmin) {
        $menu[] = ['workshop.discounts'];
        $menu[] = ['workshop.codes', 'ticket-percent-outline', route('workshop.discount-codes.index'), request()->routeIs('workshop.discount-codes.*', 'workshop.group*')];
        $menu[] = ['workshop.plans', 'layers-triple-outline', route('workshop.plans.index'), request()->routeIs('workshop.plans.*')];
        $menu[] = ['workshop.office'];
        $menu[] = ['workshop.staff', 'account-cash-outline', route('workshop.staff'), request()->routeIs('workshop.staff')];
    }
    $menu[] = ['workshop.statement', 'wallet-outline', route('workshop.statement'), request()->routeIs('workshop.statement')];
    if ($isAdmin) {
        $menu[] = ['workshop.catalog'];
        foreach (['stock' => 'warehouse', 'products' => 'school-outline', 'categories' => 'tag-multiple-outline',
            'bundles' => 'package-variant', 'stages' => 'format-list-numbered'] as $key => $icon) {
            $menu[] = ['inventory_sashes.'.($key === 'stages' ? 'stages_and_staff' : $key), $icon,
                route('inventory-sashes.'.$key.'.index'), request()->routeIs('inventory-sashes.'.$key.'.*')];
        }
        $menu[] = ['inventory_sashes.navigation'];
        $menu[] = ['inventory_sashes.select_workspace', 'view-grid-outline', route('workspace.select'), false];
        $menu[] = ['inventory_sashes.notebooks_dashboard', 'book-open-page-variant-outline', route('admin.dashboard'), false];
    }
@endphp
<div class="left-side-menu">
    <div class="h-100" data-simplebar>
        <div class="user-box text-center">
            <strong>{{ auth()->user()->name }}</strong>
            <div class="left-user-info">{{ $isAdmin ? __('inventory_sashes.admin') : 'فريق المشغل' }}</div>
        </div>
        @if($isAdmin || $actingAsEmployee)
            <button type="button" class="employee-toggle" data-switch-employee aria-haspopup="dialog" aria-label="{{ $switchLabel }}" title="{{ $switchLabel }}">
                <i class="mdi mdi-account-switch-outline" aria-hidden="true"></i>
                <span>{{ $switchLabel }}</span>
            </button>
        @endif
        <nav id="sidebar-menu" aria-label="{{ __('inventory_sashes.navigation') }}">
            <ul id="side-menu">
                @foreach($menu as $entry)
                    @if(count($entry) === 1)
                        <li class="menu-title">{{ __($entry[0]) }}</li>
                    @else
                        @php([$label, $icon, $url, $active] = $entry)
                        <li>
                            <a href="{{ $url }}" @if($active) class="active" aria-current="page" @endif>
                                <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>
                                <span>{{ __($label) }}</span>
                            </a>
                        </li>
                    @endif
                @endforeach
            </ul>
        </nav>
    </div>
</div>
