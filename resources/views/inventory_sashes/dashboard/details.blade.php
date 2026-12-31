@extends('inventory_sashes.layout')
@section('page_title', __('inventory_sashes.dashboard'))
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/sash-dashboard.css') }}?v={{ filemtime(public_path('css/sash-dashboard.css')) }}">
@endpush
@section('content')
<main class="sash-home">
    <div class="home-heading">
        <h1>{{ in_array($detail, ['preparing','group','dispatch','collect']) ? __('workshop.progress.'.$detail) : __('sash_dashboard.'.$detail) }} ({{ number_format($items->total()) }})</h1>
        <a href="{{ request()->fullUrlWithoutQuery(['detail', 'page']) }}">{{ __('sash_dashboard.back') }} <i class="mdi mdi-chevron-left home-arrow"></i></a>
    </div>
    <section class="card dash-panel">
        @if(in_array($detail, ['orders','pieces','sent','value','paid','balance','unpriced']))
            <p><bdi dir="ltr">{{ implode(' – ', $period->dates()) }}</bdi></p>
        @endif
        <div class="dash-scroll">
            <table class="dash-table">
                <thead><tr>
                    <th>{{ __('workshop.order_number') }}</th><th>{{ __('workshop.customer') }}</th>
                    <th>{{ __('sash_dashboard.date') }}</th><th>{{ __('workshop.quantity') }}</th>
                    @foreach(['value','paid','balance'] as $key)<th>{{ __('sash_dashboard.'.$key) }} ({{ __('sash_dashboard.currency') }})</th>@endforeach
                    <th>{{ __('inventory_sashes.status') }}</th>
                </tr></thead>
                <tbody>
                @forelse($items as $item)
                    @php($priced = isset($item->agreed_cents) || isset($item->subtotal_cents))
                    <tr>
                        <td><a href="{{ route('workshop.order', $item->id) }}"><bdi>#{{ $item->id }}</bdi></a></td>
                        <td>{{ $item->customer }}</td>
                        <td><bdi>{{ substr($item->created_at, 0, 10) }}</bdi></td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $priced ? number_format(\App\Services\InventorySashes\WorkshopPayment::total($item) / 100, 2) : '—' }}</td>
                        <td>{{ number_format(($item->deposit_paid ? $item->deposit_cents : 0) / 100, 2) }}</td>
                        <td>{{ $priced ? number_format(\App\Services\InventorySashes\WorkshopPayment::due($item) / 100, 2) : '—' }}</td>
                        <td>{{ \App\Services\InventorySashes\WorkshopOrderStatus::options()[$item->status]['label'] ?? $item->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">{{ __('sash_dashboard.no_orders') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </section>
</main>
@endsection
