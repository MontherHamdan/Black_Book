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

    @if($counts)
        <div class="home-counts">
            @foreach([
                ['unassigned', 'account-group-outline', 'blue'],
                ['approvals', 'clipboard-check-outline', 'orange'],
                ['help', 'help-circle-outline', 'red'],
                ['dispatch', 'truck-delivery-outline', 'green'],
            ] as [$key, $icon, $color])
                <a class="card home-count {{ $color }}" href="{{ $key === 'dispatch' ? route('workshop.orders', ['status' => $key]) : route('workshop.index', ['view' => $key]) }}">
                    <span class="home-symbol"><i class="mdi mdi-{{ $icon }}" aria-hidden="true"></i></span>
                    <span>{{ __('workshop.'.$key) }}<strong>{{ number_format($counts[$key]) }}</strong></span>
                    <i class="mdi mdi-chevron-left home-arrow" aria-hidden="true"></i>
                </a>
            @endforeach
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
                @if($recent->isNotEmpty())
                    <table>
                        <thead>
                        <tr>
                            <th scope="col">{{ __('workshop.order_number') }}</th>
                            <th scope="col">{{ __('workshop.customer') }}</th>
                            <th scope="col">{{ __('workshop.quantity') }}</th>
                            <th scope="col">{{ __('inventory_sashes.status') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('inventory_sashes.actions') }}</span></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($recent as $order)
                            <tr>
                                <td><bdi dir="ltr">#{{ $order->id }}</bdi></td>
                                <th scope="row">{{ $order->customer }}</th>
                                <td><span class="mobile-label">{{ __('workshop.quantity') }} </span>{{ $order->quantity }}</td>
                                <td>
                                    <strong>{{ \App\Services\InventorySashes\WorkshopOrderStatus::options()[$order->status]['label'] }}</strong>
                                    @if($order->status !== $order->progress)
                                        <div><span class="home-status {{ $order->progress }}">{{ __('workshop.progress.'.$order->progress) }}</span></div>
                                    @endif
                                </td>
                                <td><a class="home-details" href="{{ route('workshop.order', $order->id) }}">{{ __('workshop.show_order') }}<span class="visually-hidden"> #{{ $order->id }}</span></a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="p-4 text-center">{{ __('workshop.empty') }}</p>
                @endif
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
                        @if($key === 'production' && $counts['missing'])
                            <span class="home-status red">{{ __('workshop.missing', ['count' => $counts['missing']]) }}</span>
                        @endif
                        <i class="mdi mdi-chevron-left home-arrow" aria-hidden="true"></i>
                    </a>
                @endforeach
            </section>
        </div>
    @endif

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
