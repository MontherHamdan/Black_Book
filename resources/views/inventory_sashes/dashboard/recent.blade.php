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
