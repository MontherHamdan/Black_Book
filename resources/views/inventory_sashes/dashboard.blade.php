@extends('inventory_sashes.layout')

@section('page_title', __('inventory_sashes.workspace'))

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/sash-dashboard.css') }}?v={{ filemtime(public_path('css/sash-dashboard.css')) }}">
@endpush

@section('content')
<main class="sash-home sash-text-start">
    <div class="home-heading">
        <h1>{{ __('inventory_sashes.dashboard') }}</h1>
        @if($counts)
            <div class="home-actions">
                <a class="home-button secondary" href="{{ route('workshop.discount-codes.index') }}">
                    <i class="mdi mdi-ticket-percent-outline" aria-hidden="true"></i>{{ __('workshop.discounts') }}
                </a>
                <a class="home-button" href="{{ route('workshop.order.new') }}">
                    <i class="mdi mdi-plus" aria-hidden="true"></i>{{ __('workshop.new_order') }}
                </a>
                <a class="home-button secondary" href="{{ route(config('workshop.self_service', true) ? 'workshop.season' : 'workshop.production.new') }}">
                    <i class="mdi mdi-plus" aria-hidden="true"></i>{{ __('workshop.new_batch') }}
                </a>
            </div>
        @endif
    </div>

    @if($counts)
        @include('inventory_sashes.dashboard.filters')
        <div id="sash-metrics">
            @include('inventory_sashes.dashboard.metrics')
        </div>

        <div class="home-main">
            <section class="card home-orders">
                <div class="home-heading">
                    <h2><i class="mdi mdi-clipboard-list-outline" aria-hidden="true"></i>{{ __('workshop.open_orders') }}</h2>
                    <a href="{{ route('workshop.orders') }}">{{ __('workshop.all_orders') }}<i class="mdi mdi-chevron-left home-arrow" aria-hidden="true"></i></a>
                </div>
                <form class="home-search" action="{{ route('workshop.orders') }}" method="get" role="search">
                    <input type="search" name="search" placeholder="{{ __('workshop.lookup') }}" aria-label="{{ __('workshop.lookup') }}">
                    <button class="home-button"><i class="mdi mdi-magnify" aria-hidden="true"></i>{{ __('workshop.search') }}</button>
                </form>
                <div id="sash-recent">
                    @include('inventory_sashes.dashboard.recent')
                </div>
            </section>
            <section class="card home-links">
                <h2><i class="mdi mdi-factory" aria-hidden="true"></i>{{ __('workshop.workshop') }}</h2>
                @foreach([
                    ['production', 'factory', route('workshop.production')],
                    ['inventory', 'package-variant-closed', route('workshop.inventory')],
                    ['bags', 'qrcode-scan', route('workshop.bags')],
                    ['tasks', 'account-group-outline', route('workshop.index')],
                    ['locations', 'layers-outline', route('workshop.locations')],
                    ['staff', 'account-cash-outline', route('workshop.staff')],
                    ['statement', 'wallet-outline', route('workshop.statement')],
                    ['report_log', 'history', route('workshop.index', ['view' => 'reports'])],
                ] as [$key, $icon, $url])
                    <a href="{{ $url }}">
                        <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>{{ __('workshop.'.$key) }}
                        <i class="mdi mdi-chevron-left home-arrow" aria-hidden="true"></i>
                    </a>
                @endforeach
            </section>
        </div>
    @endif

    <section class="card storefront-setting" aria-labelledby="storefront-heading">
        <div>
            <h2 id="storefront-heading"><i class="mdi mdi-storefront-outline" aria-hidden="true"></i>{{ __('inventory_sashes.storefront') }}</h2>
            <p>{{ __($storefrontVisible ? 'inventory_sashes.storefront_enabled' : 'inventory_sashes.storefront_disabled') }}</p>
        </div>
        <form action="{{ route('inventory-sashes.storefront.update') }}" method="post">
            @csrf
            @method('PUT')
            <input type="hidden" name="visible" value="{{ $storefrontVisible ? 0 : 1 }}">
            <button type="submit" @class(['home-button', 'secondary' => $storefrontVisible])>
                <i class="mdi {{ $storefrontVisible ? 'mdi-eye-off-outline' : 'mdi-eye-outline' }}" aria-hidden="true"></i>
                {{ __($storefrontVisible ? 'inventory_sashes.storefront_hide' : 'inventory_sashes.storefront_show') }}
            </button>
        </form>
    </section>

    <section class="card home-catalog">
        <h2><i class="mdi mdi-warehouse" aria-hidden="true"></i>{{ __('workshop.catalog') }}</h2>
        <div>
            @foreach([
                ['stock', 'warehouse', 'stock'], ['products', 'school-outline', 'products'],
                ['categories', 'tag-multiple-outline', 'categories'], ['bundles', 'package-variant', 'bundles'],
                ['stages', 'format-list-numbered', 'stages_and_staff'],
            ] as [$key, $icon, $label])
                <a href="{{ route('inventory-sashes.'.$key.'.index') }}">
                    <i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i>{{ __('inventory_sashes.'.$label) }}
                </a>
            @endforeach
        </div>
    </section>
</main>
@endsection

@if($counts)
    @push('scripts')
        <script src="{{ asset('assets/js/sash-dashboard.js') }}?v={{ filemtime(public_path('assets/js/sash-dashboard.js')) }}" defer></script>
    @endpush
@endif
